<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Department;
use App\Models\Role;
use App\Models\RoleName;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HelpdeskApiTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private const PASSWORD = 'test-password-only';

    protected function setUp(): void
    {
        parent::setUp();

        config(['jwt.secret' => str_repeat('a', 32), 'helpdesk.admin_password' => self::PASSWORD]);
        $this->seed();
    }

    // TC-AUT-02, TC-AUT-03, TC-AUT-05, TC-AUT-06, TC-AUT-07
    public function test_authentication_rotates_tokens_and_revokes_sessions(): void
    {
        $this->getJson(self::API.'/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->withToken('bm90LWpzb24.e30.AA')->getJson(self::API.'/auth/me')->assertUnauthorized();
        $this->postJson(self::API.'/auth/login', ['login' => 'admin', 'password' => 'wrong'])
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
        $this->call('POST', self::API.'/auth/login', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{')
            ->assertBadRequest()->assertJsonPath('code', 'BAD_REQUEST');

        $admin = User::where('username', 'admin')->firstOrFail();
        $tokens = $this->login($admin->email)->assertJsonMissingPath('data.user.passwordHash')->json('data');
        $this->assertDatabaseHas('refresh_tokens', ['token_hash' => hash('sha256', $tokens['refreshToken'])]);
        $this->withToken($tokens['refreshToken'])->getJson(self::API.'/auth/me')->assertUnauthorized();
        $this->withToken($tokens['accessToken'])->getJson(self::API.'/auth/me')
            ->assertOk()->assertJsonPath('data.username', 'admin');

        $new = $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $tokens['refreshToken']])->assertOk()->json('data');
        $this->assertNotSame($tokens['refreshToken'], $new['refreshToken']);
        $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $tokens['refreshToken']])
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_REFRESH_TOKEN');

        $this->withToken($new['accessToken'])->postJson(self::API.'/auth/logout', ['refreshToken' => $new['refreshToken']])->assertOk();
        $this->postJson(self::API.'/auth/logout', ['refreshToken' => $new['refreshToken']])->assertOk();
        $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $new['refreshToken']])->assertUnauthorized();

        $otherSession = $this->login('admin')->json('data');
        $this->withToken($new['accessToken'])->postJson(self::API.'/auth/logout-all')->assertOk();
        $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $otherSession['refreshToken']])->assertUnauthorized();

        $anotherSession = $this->login('admin')->json('data');
        $this->withToken($anotherSession['accessToken'])->putJson(self::API.'/auth/change-password', [
            'currentPassword' => self::PASSWORD, 'newPassword' => ' new-password ',
        ])->assertOk();
        $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $anotherSession['refreshToken']])->assertUnauthorized();
        $this->postJson(self::API.'/auth/login', ['login' => 'admin', 'password' => self::PASSWORD])
            ->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
        $this->login('admin', ' new-password ');
    }

    #[DataProvider('loginRoles')]
    public function test_tc_aut_01_login_with_username_and_email_returns_the_correct_role(RoleName $role): void
    {
        $person = $this->makeAccount($role);
        foreach ([$person->username, $person->email] as $identifier) {
            $token = $this->login($identifier, 'password')->assertJsonPath('data.user.id', $person->id)
                ->assertJsonPath('data.user.roles.0.name', $role->value)->json('data.accessToken');

            $this->withToken($token)->getJson(self::API.'/auth/me')->assertOk()
                ->assertJsonPath('data.id', $person->id)->assertJsonPath('data.roles.0.name', $role->value);
        }
    }

    public static function loginRoles(): iterable
    {
        foreach (RoleName::cases() as $role) {
            yield $role->value => [$role];
        }
    }

    public function test_tc_aut_05_expired_access_token_can_be_refreshed(): void
    {
        $person = $this->makeAccount(RoleName::Employee);
        $issued = $this->login($person->username, 'password')->json('data');
        $originalTimestamp = JWT::$timestamp;
        $this->travel($issued['expiresIn'] + 1)->seconds();
        JWT::$timestamp = now()->timestamp;

        try {
            $this->withToken($issued['accessToken'])->getJson(self::API.'/auth/me')->assertUnauthorized();
            $fresh = $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $issued['refreshToken']])->assertOk()->json('data');
            $this->assertNotSame($issued['refreshToken'], $fresh['refreshToken']);
            $this->withToken($fresh['accessToken'])->getJson(self::API.'/auth/me')->assertOk()->assertJsonPath('data.id', $person->id);
        } finally {
            JWT::$timestamp = $originalTimestamp;
            $this->travelBack();
        }
    }

    // TC-ADM-01, TC-ADM-03, TC-ADM-04, TC-ADM-05, TC-ADM-06, TC-ADM-07
    public function test_admin_manages_accounts_and_reference_data(): void
    {
        $adminToken = $this->login('admin')->json('data.accessToken');
        $this->withToken($adminToken);
        $employeeRole = $this->getJson(self::API.'/roles')->assertOk()->assertJsonCount(3, 'data')
            ->json('data.0.id');
        $department = $this->postJson(self::API.'/departments', ['code' => 'OPS', 'name' => 'Vận hành'])->assertCreated()->json('data.id');
        $this->getJson(self::API."/departments/$department")->assertOk()->assertJsonPath('data.isActive', true);
        $this->getJson(self::API.'/departments?keyword=ops&page=0&size=1')->assertOk()
            ->assertJsonPath('page.number', 0)->assertJsonPath('page.totalElements', 1);
        $this->patchJson(self::API."/departments/$department", ['name' => 'Operations'])->assertOk()->assertJsonPath('data.name', 'Operations');

        $account = $this->postJson(self::API.'/users', [
            'username' => 'employee', 'email' => 'employee@example.test', 'password' => self::PASSWORD,
            'fullName' => 'Nhân viên', 'departmentId' => $department, 'roleIds' => [$employeeRole],
        ])->assertCreated()->assertJsonPath('data.isActive', true)->json('data.id');
        $this->assertTrue(Hash::check(self::PASSWORD, User::findOrFail($account)->password_hash));
        $this->getJson(self::API."/users/$account")->assertOk()->assertJsonPath('data.department.id', $department);
        $this->getJson(self::API."/users?roleId=$employeeRole&isActive=true&keyword=EMPLOYEE")
            ->assertOk()->assertJsonPath('page.totalElements', 1);
        $this->patchJson(self::API."/users/$account", ['phone' => '0123456789', 'username' => 'employee'])
            ->assertOk()->assertJsonPath('data.phone', '0123456789');
        $this->putJson(self::API."/users/$account/roles", ['roleIds' => [$employeeRole, $employeeRole]])
            ->assertOk()->assertJsonCount(1, 'data.roles');
        $this->putJson(self::API."/users/$account/roles", ['roleIds' => [999999]])
            ->assertUnprocessable()->assertJsonPath('code', 'INVALID_DATA');
        $this->getJson(self::API."/users/$account")->assertOk()->assertJsonPath('data.roles.0.id', $employeeRole);

        $this->postJson(self::API.'/categories', ['code' => 'ARCHIVE', 'name' => 'Archived', 'isActive' => false])->assertCreated();
        $employeeTokens = $this->login('employee')->json('data');
        $this->withToken($employeeTokens['accessToken'])->getJson(self::API.'/users')->assertForbidden();
        $this->getJson(self::API.'/categories?isActive=false')->assertForbidden();
        $this->getJson(self::API.'/categories?keyword=ARCHIVE')->assertOk()->assertJsonCount(0, 'data');

        $this->withToken($adminToken)->patchJson(self::API."/users/$account/status", ['isActive' => false])->assertOk();
        $this->withToken($employeeTokens['accessToken'])->getJson(self::API.'/auth/me')
            ->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DISABLED');
        $this->postJson(self::API.'/auth/refresh', ['refreshToken' => $employeeTokens['refreshToken']])->assertUnauthorized();
        $this->postJson(self::API.'/auth/login', ['login' => 'employee', 'password' => self::PASSWORD])
            ->assertForbidden()->assertJsonPath('code', 'ACCOUNT_DISABLED');
        $this->withToken($adminToken)->patchJson(self::API."/users/$account/status", ['isActive' => true])
            ->assertOk()->assertJsonPath('data.isActive', true);
        $this->login('employee')->assertJsonPath('data.user.id', $account);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->withToken($adminToken)->patchJson(self::API."/users/$admin->id/status", ['isActive' => false])
            ->assertConflict()->assertJsonPath('code', 'LAST_ACTIVE_ADMIN');
        $this->putJson(self::API."/users/$admin->id/roles", ['roleIds' => [$employeeRole]])->assertConflict()
            ->assertJsonPath('code', 'LAST_ACTIVE_ADMIN');
        $this->assertTrue($admin->fresh()->hasRole(RoleName::Admin));
        $this->postJson(self::API.'/departments', ['code' => 'OPS', 'name' => 'Trùng mã'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_tc_adm_01_admin_creates_technician_and_tc_adm_02_rejects_duplicate_accounts(): void
    {
        $adminToken = $this->login('admin')->json('data.accessToken');
        $this->withToken($adminToken);
        $department = Department::where('code', 'IT')->firstOrFail()->id;
        $roleId = Role::where('name', RoleName::Technician->value)->firstOrFail()->id;
        $profile = [
            'username' => 'qa.technician', 'email' => 'qa.technician@example.test', 'password' => self::PASSWORD,
            'fullName' => 'QA kỹ thuật viên', 'departmentId' => $department, 'roleIds' => [$roleId],
        ];

        $this->postJson(self::API.'/users', $profile)->assertCreated()
            ->assertJsonPath('data.roles.0.name', 'TECHNICIAN')->assertJsonPath('data.department.id', $department);
        $this->login($profile['email'])->assertJsonPath('data.user.roles.0.name', 'TECHNICIAN');

        foreach ([['email' => 'qa.other@example.test'], ['username' => 'qa.other']] as $changes) {
            $this->postJson(self::API.'/users', array_replace($profile, $changes))
                ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        }
        $this->assertDatabaseCount('users', 2);
    }

    public function test_tc_adm_06_active_category_is_available_and_can_be_used_by_an_employee(): void
    {
        $employee = $this->makeAccount(RoleName::Employee);
        $category = $this->withToken($this->login('admin')->json('data.accessToken'))
            ->postJson(self::API.'/categories', ['code' => 'QA_NET', 'name' => 'Mạng kiểm thử'])->assertCreated()->json('data.id');

        $this->withToken($this->login($employee->username, 'password')->json('data.accessToken'))
            ->getJson(self::API.'/categories?isActive=true&keyword=QA_NET')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $category);
        $this->postJson(self::API.'/tickets', $this->vpnPayload(['categoryId' => $category]))
            ->assertCreated()->assertJsonPath('data.category.id', $category);
    }

    // TC-TKT-01, TC-TKT-03, TC-TKT-04, TC-TKT-06 to TC-TKT-13, TC-TKT-20, TC-COM-01
    public function test_ticket_workflow_applies_permissions_and_records_history(): void
    {
        $employee = User::factory()->create();
        $stranger = User::factory()->create();
        $technician = User::factory()->create();
        $technician->roles()->sync([Role::where('name', RoleName::Technician->value)->firstOrFail()->id]);
        $employeeToken = $this->login($employee->username, 'password')->json('data.accessToken');
        $strangerToken = $this->login($stranger->username, 'password')->json('data.accessToken');
        $technicianToken = $this->login($technician->username, 'password')->json('data.accessToken');
        $adminToken = $this->login('admin')->json('data.accessToken');

        $payload = [
            'title' => 'Printer error', 'description' => 'The printer is offline',
            'categoryId' => Category::where('code', 'PRINTER')->firstOrFail()->id,
            'priority' => 'MEDIUM', 'requesterId' => $stranger->id,
        ];

        $this->withToken($employeeToken)->postJson(self::API.'/tickets', array_replace($payload, ['priority' => 'URGENT']))
            ->assertUnprocessable()->assertJsonPath('code', 'PRIORITY_NOT_ALLOWED');
        $ticket = $this->postJson(self::API.'/tickets', $payload)->assertCreated()->assertJsonPath('data.status', 'NEW')
            ->assertJsonPath('data.requester.id', $employee->id)->assertJsonPath('data.assignee', null)->json('data');
        $this->assertMatchesRegularExpression('/^HD-\d{4}-\d{6,}$/', $ticket['ticketCode']);
        $path = self::API.'/tickets/'.$ticket['id'];

        $this->withToken($strangerToken)->getJson($path)->assertForbidden();
        $this->getJson(self::API.'/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($technicianToken)->getJson(self::API.'/tickets?keyword=printer&status=NEW')
            ->assertOk()->assertJsonPath('data.0.id', $ticket['id']);
        $this->withToken($employeeToken)->patchJson($path, ['title' => 'New printer error'])
            ->assertOk()->assertJsonPath('data.title', 'New printer error');
        $this->patchJson($path.'/assignee', ['assigneeId' => $technician->id])->assertForbidden();
        $this->patchJson($path.'/status', ['status' => 'CANCELLED'])->assertUnprocessable();

        $this->withToken($technicianToken)->patchJson($path.'/assignee', ['assigneeId' => $technician->id])
            ->assertOk()->assertJsonPath('data.status', 'ASSIGNED');
        $this->withToken($adminToken)->patchJson($path.'/assignee', [])
            ->assertUnprocessable()->assertJsonPath('code', 'INVALID_ASSIGNEE');
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->withToken($adminToken)->patchJson($path.'/assignee', ['assigneeId' => null])
            ->assertOk()->assertJsonPath('data.status', 'NEW')->assertJsonPath('data.assignee', null);
        $this->patchJson($path.'/assignee', ['assigneeId' => $technician->id])->assertOk()
            ->assertJsonPath('data.status', 'ASSIGNED')->assertJsonPath('data.assignee.id', $technician->id);
        $this->assertDatabaseHas('ticket_histories', [
            'ticket_id' => $ticket['id'], 'actor_id' => $admin->id, 'action' => 'ASSIGNED', 'new_value' => (string) $technician->id,
        ]);
        $this->withToken($technicianToken);
        $this->patchJson($path, ['dueAt' => '2027-01-03T09:30:00+07:00'])
            ->assertForbidden();
        $this->withToken($adminToken)->patchJson($path, ['dueAt' => '2027-01-03T09:30:00+07:00'])
            ->assertOk()->assertJsonPath('data.dueAt', '2027-01-03T02:30:00+00:00');
        $this->withToken($technicianToken)->patchJson($path.'/status', ['status' => 'COMPLETED'])->assertConflict()->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
        $this->patchJson($path.'/status', ['status' => 'IN_PROGRESS'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'WAITING_FOR_USER'])->assertOk();
        $this->postJson($path.'/comments', ['content' => 'Internal note', 'isInternal' => true])->assertCreated();
        $this->getJson($path)->assertOk()->assertJsonPath('data.firstRespondedAt', null);
        $this->postJson($path.'/comments', ['content' => 'Please send more information'])->assertCreated();
        $this->assertNotNull($this->getJson($path)->assertOk()->json('data.firstRespondedAt'));

        $this->withToken($employeeToken)->postJson($path.'/comments', ['content' => 'Internal', 'isInternal' => true])->assertForbidden();
        $this->postJson($path.'/comments', ['content' => 'Here are the printer details'])->assertCreated();
        $this->getJson($path.'/comments')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('page.totalElements', 2)->assertJsonMissing(['content' => 'Internal note']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');
        $this->getJson($path.'/history')->assertOk()->assertJsonMissing(['description' => 'Internal note']);

        $createdDate = substr($ticket['createdAt'], 0, 10);
        $report = self::API.'/tickets?'.http_build_query([
            'status' => 'COMPLETED', 'createdFrom' => $createdDate, 'createdTo' => $createdDate, 'size' => 1,
        ]);
        $older = Ticket::findOrFail($ticket['id'])->replicate();
        $older->forceFill([
            'ticket_code' => 'QA-COMPLETED-OLD', 'status' => 'COMPLETED',
            'created_at' => now()->subDays(2), 'resolved_at' => now()->subDay(),
        ])->save();
        $this->withToken($adminToken)->getJson($report)->assertOk()->assertJsonPath('page.totalElements', 0);

        $completion = $this->withToken($technicianToken)->patchJson($path.'/status', ['status' => 'COMPLETED'])
            ->assertOk()->assertJsonPath('data.status', 'COMPLETED');
        $this->assertNotNull($completion->json('data.resolvedAt'));
        $this->postJson($path.'/comments', ['content' => 'Follow-up'])->assertConflict()->assertJsonPath('code', 'TICKET_NOT_EDITABLE');
        $this->getJson($path.'/history')->assertOk()->assertJsonPath('data.0.action', 'CREATED')
            ->assertJsonFragment(['fieldName' => 'status', 'oldValue' => 'WAITING_FOR_USER', 'newValue' => 'IN_PROGRESS'])
            ->assertJsonFragment(['fieldName' => 'status', 'newValue' => 'COMPLETED']);
        $this->assertDatabaseHas('tickets', ['id' => $ticket['id'], 'status' => 'COMPLETED']);
        $this->withToken($adminToken)->getJson($report)->assertOk()->assertJsonPath('page.totalElements', 1)
            ->assertJsonPath('data.0.id', $ticket['id']);
        $this->postJson($path.'/comments', ['content' => 'QA comment after completion'])
            ->assertConflict()->assertJsonPath('code', 'TICKET_NOT_EDITABLE');
        $this->assertDatabaseMissing('ticket_comments', ['ticket_id' => $ticket['id'], 'content' => 'QA comment after completion']);
        $this->withToken($employeeToken)->getJson($path)->assertOk()->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.resolvedAt', $completion->json('data.resolvedAt'));
        $this->getJson($path.'/comments')->assertOk()->assertJsonFragment(['content' => 'Please send more information']);

        $another = $this->withToken($employeeToken)->postJson(self::API.'/tickets', $payload)->assertCreated()->json('data.id');
        $this->patchJson(self::API."/tickets/$another/status", ['status' => 'CANCELLED', 'reason' => 'Printer works again'])
            ->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->assertDatabaseHas('ticket_histories', ['ticket_id' => $another, 'description' => 'Printer works again']);
    }

    #[DataProvider('incompleteTicketFields')]
    public function test_tc_tkt_02_required_ticket_fields_cannot_be_omitted(string $missing): void
    {
        $employee = $this->makeAccount(RoleName::Employee);
        $payload = $this->vpnPayload();
        unset($payload[$missing]);

        $this->withToken($this->login($employee->username, 'password')->json('data.accessToken'))
            ->postJson(self::API.'/tickets', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('tickets', 0);
    }

    public static function incompleteTicketFields(): iterable
    {
        foreach (['title', 'description', 'categoryId'] as $field) {
            yield $field => [$field];
        }
    }

    public function test_tc_tkt_05_filters_sorts_and_paginates_ticket_results(): void
    {
        $this->withToken($this->login('admin')->json('data.accessToken'));
        $first = $this->postJson(self::API.'/tickets', $this->vpnPayload(['title' => 'QA VPN A']))->assertCreated()->json('data');
        $second = $this->postJson(self::API.'/tickets', $this->vpnPayload(['title' => 'QA VPN B']))->assertCreated()->json('data');
        $this->postJson(self::API.'/tickets', $this->vpnPayload(['title' => 'QA VPN C', 'priority' => 'LOW']))->assertCreated();

        $query = self::API.'/tickets?'.http_build_query([
            'keyword' => 'QA VPN', 'status' => 'NEW', 'priority' => 'HIGH', 'sort' => 'title,desc', 'size' => 1,
        ]);
        $this->getJson($query.'&page=0')->assertOk()->assertJsonPath('page.totalElements', 2)
            ->assertJsonPath('page.totalPages', 2)->assertJsonPath('data.0.id', $second['id']);
        $this->getJson($query.'&page=1')->assertOk()->assertJsonPath('page.number', 1)->assertJsonPath('data.0.id', $first['id']);
        $this->getJson(self::API.'/tickets?keyword='.$first['ticketCode'])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first['id']);
        $this->getJson(self::API.'/tickets?keyword=not-found-qa')->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('page.totalElements', 0);
    }

    public function test_tc_tkt_17_tc_tkt_18_tc_tkt_19_guard_cancellation_and_state_transitions(): void
    {
        $employee = $this->makeAccount(RoleName::Employee);
        $technician = $this->makeAccount(RoleName::Technician);
        $employeeToken = $this->login($employee->username, 'password')->json('data.accessToken');
        $adminToken = $this->login('admin')->json('data.accessToken');
        $assigned = $this->withToken($employeeToken)->postJson(self::API.'/tickets', $this->vpnPayload())
            ->assertCreated()->json('data.id');
        $processing = $this->postJson(self::API.'/tickets', $this->vpnPayload())->assertCreated()->json('data.id');

        $this->withToken($adminToken)->patchJson(self::API."/tickets/$processing/status", ['status' => 'COMPLETED'])
            ->assertConflict()->assertJsonPath('code', 'INVALID_STATUS_TRANSITION');
        $this->getJson(self::API."/tickets/$processing")->assertOk()->assertJsonPath('data.status', 'NEW');
        $this->assertDatabaseMissing('ticket_histories', ['ticket_id' => $processing, 'new_value' => 'COMPLETED']);
        foreach ([$assigned, $processing] as $id) {
            $this->patchJson(self::API."/tickets/$id/assignee", ['assigneeId' => $technician->id])->assertOk();
        }
        $this->patchJson(self::API."/tickets/$processing/status", ['status' => 'IN_PROGRESS'])->assertOk();

        $this->withToken($employeeToken)->patchJson(self::API."/tickets/$assigned/status", ['status' => 'CANCELLED'])
            ->assertUnprocessable()->assertJsonPath('code', 'CANCELLATION_REASON_REQUIRED');
        $this->patchJson(self::API."/tickets/$assigned/status", ['status' => 'CANCELLED', 'reason' => 'Sự cố đã tự hết'])
            ->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->assertDatabaseHas('ticket_histories', [
            'ticket_id' => $assigned, 'actor_id' => $employee->id, 'description' => 'Sự cố đã tự hết', 'new_value' => 'CANCELLED',
        ]);
        $this->patchJson(self::API."/tickets/$processing/status", ['status' => 'CANCELLED', 'reason' => 'Hủy lúc xử lý'])
            ->assertForbidden();
        $this->getJson(self::API."/tickets/$processing")->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');
    }

    // TC-COM-01 to TC-COM-04
    public function test_live_comments_count_only_other_authors_and_visible_messages(): void
    {
        $updates = fn (array $cursors) => self::API.'/tickets/comment-updates?'.http_build_query(['readAfter' => $cursors]);
        $employee = User::factory()->create();
        $stranger = User::factory()->create();
        $technician = User::factory()->create();
        $technician->roles()->sync([Role::where('name', RoleName::Technician->value)->firstOrFail()->id]);
        $employeeToken = $this->login($employee->username, 'password')->json('data.accessToken');
        $strangerToken = $this->login($stranger->username, 'password')->json('data.accessToken');
        $technicianToken = $this->login($technician->username, 'password')->json('data.accessToken');
        $adminToken = $this->login('admin')->json('data.accessToken');
        $id = $this->withToken($employeeToken)->postJson(self::API.'/tickets', [
            'title' => 'Live comments', 'description' => 'Test comment updates',
            'categoryId' => Category::where('code', 'PRINTER')->firstOrFail()->id, 'priority' => 'MEDIUM',
        ])->assertCreated()->json('data.id');
        $path = self::API."/tickets/$id";
        $empty = $this->postJson(self::API.'/tickets', [
            'title' => 'No comments', 'description' => 'Separate cursor',
            'categoryId' => Category::where('code', 'PRINTER')->firstOrFail()->id, 'priority' => 'LOW',
        ])->assertCreated()->json('data.id');
        $hidden = $this->withToken($strangerToken)->postJson(self::API.'/tickets', [
            'title' => 'Another requester', 'description' => 'Not visible to the employee',
            'categoryId' => Category::where('code', 'PRINTER')->firstOrFail()->id, 'priority' => 'LOW',
        ])->assertCreated()->json('data.id');
        $this->withToken($employeeToken)->getJson($updates([$id => '0', $empty => '0', $hidden => '0', 999999 => '0']))->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonFragment(['ticketId' => $id, 'unreadCount' => 0])
            ->assertJsonFragment(['ticketId' => $empty, 'unreadCount' => 0])->assertJsonMissing(['ticketId' => $hidden]);
        $this->getJson($path.'/comments?readAfterId=0')->assertOk()
            ->assertJsonPath('sync.latestId', '0')->assertJsonPath('sync.unreadCount', 0);
        $this->withToken($technicianToken)->patchJson($path.'/assignee', ['assigneeId' => $technician->id])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'IN_PROGRESS'])->assertOk();
        $public = $this->postJson($path.'/comments', ['content' => 'Public reply'])->assertCreated()->json('data.id');
        $private = $this->postJson($path.'/comments', ['content' => 'Secret note', 'isInternal' => true])->assertCreated()->json('data.id');
        $this->withToken($adminToken)->postJson($path.'/comments', ['content' => 'Admin note', 'isInternal' => true])->assertCreated();

        $this->withToken($employeeToken)->getJson($path.'/comments?readAfterId=0&size=1&sort=id,desc')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('sync.latestId', (string) $public)
            ->assertJsonPath('sync.unreadCount', 1)->assertJsonPath('sync.canReadInternal', false)
            ->assertJsonPath('page.totalElements', 1)->assertJsonMissing(['content' => 'Secret note']);
        $own = $this->postJson($path.'/comments', ['content' => 'My reply'])->assertCreated()->json('data.id');
        $this->getJson($path.'/comments?readAfterId='.$public)->assertOk()
            ->assertJsonPath('sync.latestId', (string) $own)->assertJsonPath('sync.unreadCount', 0);
        $this->getJson($updates([$id => '0', $empty => '0']))->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['ticketId' => $id, 'unreadCount' => 1])->assertJsonFragment(['ticketId' => $empty, 'unreadCount' => 0]);
        $this->getJson($updates([$id => '0']))->assertOk()->assertJsonPath('data.0.unreadCount', 1);
        $this->getJson($updates([$id => (string) $public]))->assertOk()->assertJsonPath('data.0.unreadCount', 0);
        $this->withToken($technicianToken)->getJson($updates([$id => '0']))->assertOk()->assertJsonPath('data.0.unreadCount', 2);
        $this->withToken($adminToken)->getJson($updates([$id => '0']))->assertOk()->assertJsonPath('data.0.unreadCount', 3);
        $this->postJson(self::API."/tickets/$empty/comments", ['content' => 'Reply for the other ticket'])->assertCreated();
        $this->postJson(self::API."/tickets/$empty/comments", ['content' => 'Private queue note', 'isInternal' => true])->assertCreated();
        $this->withToken($technicianToken)->getJson($updates([$empty => '0']))->assertOk()->assertJsonPath('data.0.unreadCount', 1);
        $this->withToken($employeeToken)->getJson($updates([$id => (string) $own, $empty => '0']))->assertOk()
            ->assertJsonFragment(['ticketId' => $id, 'unreadCount' => 0])->assertJsonFragment(['ticketId' => $empty, 'unreadCount' => 1]);
        $this->withToken($technicianToken)->getJson($path.'/comments?readAfterId=0&size=1')->assertOk()
            ->assertJsonPath('sync.unreadCount', 2)->assertJsonPath('sync.canReadInternal', true)
            ->assertJsonPath('page.totalElements', 4)->assertJsonCount(1, 'data');
        $this->getJson($path.'/comments?readAfterId='.$private)->assertOk()->assertJsonPath('sync.unreadCount', 2);
        $this->withToken($adminToken)->getJson($path.'/comments?readAfterId=0')->assertOk()
            ->assertJsonPath('sync.unreadCount', 3)->assertJsonPath('sync.latestId', (string) $own);
        $this->getJson($path.'/comments?readAfterId='.$own)->assertOk()->assertJsonPath('sync.unreadCount', 0);
        $this->getJson($path.'/comments')->assertOk()->assertJsonMissingPath('sync');
        foreach (['-1', 'abc', '01', '9999999999999999999', '%5B1%5D', '1.5'] as $invalid) {
            $this->getJson($path.'/comments?readAfterId='.$invalid)->assertUnprocessable()->assertJsonPath('code', 'INVALID_READ_CURSOR');
            $this->getJson($updates([$id => $invalid]))->assertUnprocessable()->assertJsonPath('code', 'INVALID_READ_CURSOR');
        }
        $this->getJson(self::API.'/tickets/comment-updates')->assertUnprocessable();
        $this->getJson($updates(['0' => '0']))->assertUnprocessable();
        $this->getJson($updates(['bad' => '0']))->assertUnprocessable();
        $this->getJson($updates([$id => ['0']]))->assertUnprocessable();
        $this->getJson($updates(array_fill(1, 101, '0')))->assertUnprocessable();
        $this->getJson($path.'/comments?readAfterId[]=1')->assertUnprocessable();
        $this->withToken($strangerToken)->getJson($path.'/comments?readAfterId=0')->assertForbidden()->assertJsonMissingPath('sync');
        $this->getJson($updates([$id => '0']))->assertOk()->assertJsonCount(0, 'data');

        // Status changes and internal visibility are refreshed with each poll.
        $this->withToken($technicianToken)->patchJson($path.'/status', ['status' => 'WAITING_FOR_USER', 'reason' => 'Need details'])->assertOk();
        $this->withToken($employeeToken)->getJson($path.'/comments?readAfterId='.$own)->assertOk()
            ->assertJsonPath('sync.ticket.status', 'WAITING_FOR_USER');
        $this->postJson($path.'/comments', ['content' => 'Details supplied'])->assertCreated();
        $this->withToken($technicianToken)->getJson($path.'/comments?readAfterId='.$own)->assertOk()
            ->assertJsonPath('sync.ticket.status', 'IN_PROGRESS')->assertJsonPath('sync.unreadCount', 1);
        $stranger->roles()->sync([Role::where('name', RoleName::Technician->value)->firstOrFail()->id]);
        $this->withToken($adminToken)->patchJson($path.'/assignee', ['assigneeId' => $stranger->id])->assertOk();
        $this->withToken($technicianToken)->getJson($path.'/comments?readAfterId=0')->assertForbidden()->assertJsonMissingPath('sync');
        $this->getJson($updates([$id => '0']))->assertOk()->assertJsonCount(0, 'data');
        $this->withHeader('Authorization', '')->getJson($updates([$id => '0']))->assertUnauthorized();
    }

    // TC-TKT-14, TC-TKT-15, TC-TKT-16, TC-TKT-21
    public function test_technician_handoff_uses_restricted_candidates_and_cannot_edit_ticket_information(): void
    {
        $roleId = Role::where('name', RoleName::Technician->value)->firstOrFail()->id;
        $employee = User::factory()->create();
        $technician = User::factory()->create(['full_name' => 'Assigned technician']);
        $recipient = User::factory()->create(['full_name' => 'Candidate A']);
        $other = User::factory()->create(['full_name' => 'Candidate B']);
        $inactive = User::factory()->create(['full_name' => 'Inactive', 'is_active' => false]);
        foreach ([$technician, $recipient, $other, $inactive] as $person) {
            $person->roles()->sync([$roleId]);
        }
        $techToken = $this->login($technician->username, 'password')->json('data.accessToken');
        $recipientToken = $this->login($recipient->username, 'password')->json('data.accessToken');
        $employeeToken = $this->login($employee->username, 'password')->json('data.accessToken');
        $adminToken = $this->login('admin')->json('data.accessToken');
        $payload = ['title' => 'Transfer test', 'description' => 'Original details', 'priority' => 'MEDIUM',
            'categoryId' => Category::where('code', 'PRINTER')->firstOrFail()->id];
        $id = $this->withToken($employeeToken)->postJson(self::API.'/tickets', $payload)->assertCreated()->json('data.id');
        $path = self::API."/tickets/$id";
        $this->getJson($path.'/assignees')->assertForbidden();
        $this->withToken($techToken)->getJson($path.'/assignees')->assertForbidden();
        $this->patchJson($path.'/assignee', ['assigneeId' => $technician->id])->assertOk();
        $this->getJson($path.'/assignees?size=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('page.totalElements', 2)->assertJsonPath('data.0.id', $recipient->id)
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.username')
            ->assertJsonMissingPath('data.0.phone')->assertJsonMissingPath('data.0.roles')
            ->assertJsonMissingPath('data.0.password_hash')->assertJsonStructure(['data' => [['id', 'fullName', 'department' => ['id', 'name']]]]);
        $this->getJson($path.'/assignees?page=1&size=1')->assertOk()->assertJsonPath('data.0.id', $other->id);
        $this->getJson($path.'/assignees?keyword=Candidate%20B')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
        $this->getJson($path.'/assignees')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $technician->id, 'fullName' => $technician->full_name])
            ->assertJsonMissing(['id' => $inactive->id, 'fullName' => $inactive->full_name]);
        $before = Ticket::findOrFail($id)->getAttributes();
        $historyCount = TicketHistory::where('ticket_id', $id)->count();
        foreach (['title' => 'Forbidden', 'description' => 'Forbidden', 'categoryId' => $payload['categoryId'], 'priority' => 'URGENT', 'dueAt' => '2027-01-03T09:30:00+07:00'] as $field => $value) {
            $this->patchJson($path, [$field => $value])->assertForbidden();
        }
        $this->assertSame($before, Ticket::findOrFail($id)->getAttributes());
        $this->assertSame($historyCount, TicketHistory::where('ticket_id', $id)->count());
        $this->patchJson($path.'/assignee', ['assigneeId' => $inactive->id])->assertUnprocessable();
        $this->patchJson($path.'/assignee', ['assigneeId' => $employee->id])->assertUnprocessable();
        $this->withToken($recipientToken)->getJson($path.'/assignees')->assertForbidden();
        $this->withToken($techToken)->patchJson($path.'/status', ['status' => 'IN_PROGRESS'])->assertOk();
        $this->patchJson($path.'/assignee', ['assigneeId' => $recipient->id])->assertOk()
            ->assertJsonPath('data.status', 'IN_PROGRESS')->assertJsonPath('data.assignee.id', $recipient->id);
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/assignees')->assertForbidden();
        $this->patchJson($path.'/status', ['status' => 'COMPLETED'])->assertForbidden();
        $this->withToken($recipientToken)->getJson($path.'/assignees')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($path.'/history')->assertOk()->assertJsonFragment(['fieldName' => 'assignee_id', 'newValue' => (string) $recipient->id]);
        $this->patchJson($path, ['title' => 'Forbidden for new assignee'])->assertForbidden();
        $this->postJson($path.'/comments', ['content' => 'Public handoff reply'])->assertCreated();
        $this->postJson($path.'/comments', ['content' => 'Private handoff note', 'isInternal' => true])->assertCreated();
        $this->withToken($adminToken)->getJson($path.'/assignees')->assertOk();
        $this->patchJson($path, ['title' => 'Admin updated', 'priority' => 'URGENT'])->assertOk()
            ->assertJsonPath('data.title', 'Admin updated')->assertJsonPath('data.priority', 'URGENT');
        $this->withToken($recipientToken)->patchJson($path.'/status', ['status' => 'COMPLETED'])->assertOk();
        $this->getJson($path.'/assignees')->assertConflict();

        // A technician's own requester ticket also cannot bypass the edit restriction.
        $this->withToken($techToken)->postJson(self::API.'/tickets', $payload)->assertForbidden();
        $own = $this->withToken($employeeToken)->postJson(self::API.'/tickets', $payload)->assertCreated()->json('data.id');
        Ticket::whereKey($own)->update(['requester_id' => $technician->id]);
        $this->withToken($techToken);
        $this->patchJson(self::API."/tickets/$own", ['title' => 'Requester bypass'])->assertForbidden();
        $technician->roles()->attach(Role::where('name', RoleName::Admin->value)->firstOrFail()->id);
        $this->patchJson(self::API."/tickets/$own", ['title' => 'Admin role wins'])->assertOk();
        $this->withHeader('Authorization', '')->getJson($path.'/assignees')->assertUnauthorized();
    }

    private function makeAccount(RoleName $role): User
    {
        $person = User::factory()->create();
        $person->roles()->sync([Role::where('name', $role->value)->firstOrFail()->id]);

        return $person;
    }

    private function vpnPayload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'QA kiểm tra VPN', 'description' => 'Không kết nối VPN trên Windows',
            'categoryId' => Category::where('code', 'NETWORK')->firstOrFail()->id,
            'priority' => 'HIGH',
        ], $overrides);
    }

    private function login(string $login, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson(self::API.'/auth/login', compact('login', 'password'))->assertOk();
    }
}
