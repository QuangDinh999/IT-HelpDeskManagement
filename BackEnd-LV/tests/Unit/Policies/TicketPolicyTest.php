<?php

namespace Tests\Unit\Policies;

use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Policies\TicketPolicy;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TicketPolicyTest extends TestCase
{
    #[DataProvider('accessCases')]
    public function test_ticket_access_by_role_ownership_and_assignment(array $roles, int $userId, TicketStatus $status, ?int $assigneeId, array $expected): void
    {
        $policy = new TicketPolicy;
        $user = $this->user($userId, $roles);
        $ticket = $this->ticket($status, $assigneeId);

        self::assertSame($expected, [
            'view' => $policy->view($user, $ticket),
            'update' => $policy->update($user, $ticket),
            'support' => $policy->support($user, $ticket),
            'publicComment' => $policy->comment($user, $ticket, false),
            'internalComment' => $policy->comment($user, $ticket, true),
        ]);
    }

    public static function accessCases(): iterable
    {
        $none = ['view' => false, 'update' => false, 'support' => false, 'publicComment' => false, 'internalComment' => false];
        $owner = ['view' => true, 'update' => true, 'support' => false, 'publicComment' => true, 'internalComment' => false];
        $support = ['view' => true, 'update' => false, 'support' => true, 'publicComment' => true, 'internalComment' => true];
        $admin = array_fill_keys(array_keys($none), true);

        yield 'employee owns new ticket' => [['EMPLOYEE'], 1, TicketStatus::New, null, $owner];
        yield 'employee owns assigned ticket' => [['EMPLOYEE'], 1, TicketStatus::Assigned, 2, $owner];
        yield 'employee owns processing ticket' => [['EMPLOYEE'], 1, TicketStatus::InProgress, 2, [...$owner, 'update' => false]];
        yield 'employee owns waiting ticket' => [['EMPLOYEE'], 1, TicketStatus::WaitingForUser, 2, [...$owner, 'update' => false]];
        yield 'employee cannot read another ticket' => [['EMPLOYEE'], 3, TicketStatus::Assigned, 2, $none];
        yield 'employee cannot read unassigned queue' => [['EMPLOYEE'], 3, TicketStatus::New, null, $none];
        yield 'technician sees new queue' => [['TECHNICIAN'], 2, TicketStatus::New, null, [...$none, 'view' => true]];
        yield 'unassigned processing ticket is not public queue' => [['TECHNICIAN'], 2, TicketStatus::InProgress, null, $none];
        yield 'assigned technician can support but never edit fields' => [['TECHNICIAN'], 2, TicketStatus::Assigned, 2, $support];
        yield 'old technician loses access after handoff' => [['TECHNICIAN'], 2, TicketStatus::InProgress, 3, $none];
        yield 'technician requester cannot edit own ticket' => [['TECHNICIAN', 'EMPLOYEE'], 1, TicketStatus::Assigned, 2, [...$owner, 'update' => false]];
        yield 'admin can manage another ticket' => [['ADMIN'], 3, TicketStatus::InProgress, 2, $admin];
        yield 'admin role takes precedence over technician' => [['ADMIN', 'TECHNICIAN'], 3, TicketStatus::Assigned, 2, $admin];
    }

    #[DataProvider('assignmentCases')]
    public function test_claim_handoff_and_unassignment_permissions(array $roles, int $userId, TicketStatus $status, ?int $currentAssignee, ?int $nextAssignee, bool $expected): void
    {
        self::assertSame($expected, (new TicketPolicy)->assign($this->user($userId, $roles), $this->ticket($status, $currentAssignee), $nextAssignee));
    }

    public static function assignmentCases(): iterable
    {
        yield 'admin assigns' => [['ADMIN'], 3, TicketStatus::New, null, 2, true];
        yield 'admin unassigns' => [['ADMIN'], 3, TicketStatus::Assigned, 2, null, true];
        yield 'employee cannot assign own ticket' => [['EMPLOYEE'], 1, TicketStatus::New, null, 2, false];
        yield 'technician claims new ticket for self' => [['TECHNICIAN'], 2, TicketStatus::New, null, 2, true];
        yield 'technician cannot assign queue ticket to someone else' => [['TECHNICIAN'], 2, TicketStatus::New, null, 3, false];
        yield 'technician cannot unassign' => [['TECHNICIAN'], 2, TicketStatus::Assigned, 2, null, false];
        yield 'assigned technician can hand off' => [['TECHNICIAN'], 2, TicketStatus::InProgress, 2, 3, true];
        yield 'old technician cannot assign after handoff' => [['TECHNICIAN'], 2, TicketStatus::InProgress, 3, 2, false];
        yield 'technician cannot steal assigned ticket' => [['TECHNICIAN'], 3, TicketStatus::Assigned, 2, 3, false];
        yield 'technician cannot claim unassigned non-new ticket' => [['TECHNICIAN'], 2, TicketStatus::InProgress, null, 2, false];
    }

    #[DataProvider('statusCases')]
    public function test_status_authorization_is_separate_from_workflow_validation(array $roles, int $userId, TicketStatus $current, TicketStatus $next, bool $expected): void
    {
        self::assertSame($expected, (new TicketPolicy)->changeStatus($this->user($userId, $roles), $this->ticket($current, 2), $next));
    }

    public static function statusCases(): iterable
    {
        yield 'requester cancels new ticket' => [['EMPLOYEE'], 1, TicketStatus::New, TicketStatus::Cancelled, true];
        yield 'requester cancels assigned ticket' => [['EMPLOYEE'], 1, TicketStatus::Assigned, TicketStatus::Cancelled, true];
        yield 'requester cannot cancel processing ticket' => [['EMPLOYEE'], 1, TicketStatus::InProgress, TicketStatus::Cancelled, false];
        yield 'another employee cannot cancel' => [['EMPLOYEE'], 3, TicketStatus::New, TicketStatus::Cancelled, false];
        yield 'requester cannot complete' => [['EMPLOYEE'], 1, TicketStatus::InProgress, TicketStatus::Completed, false];
        yield 'assigned technician starts processing' => [['TECHNICIAN'], 2, TicketStatus::Assigned, TicketStatus::InProgress, true];
        yield 'assigned technician completes' => [['TECHNICIAN'], 2, TicketStatus::InProgress, TicketStatus::Completed, true];
        yield 'assigned technician cannot cancel requester ticket' => [['TECHNICIAN'], 2, TicketStatus::Assigned, TicketStatus::Cancelled, false];
        yield 'unassigned technician cannot complete' => [['TECHNICIAN'], 3, TicketStatus::InProgress, TicketStatus::Completed, false];
        yield 'admin cancels processing ticket' => [['ADMIN'], 3, TicketStatus::InProgress, TicketStatus::Cancelled, true];
        yield 'admin completes' => [['ADMIN'], 3, TicketStatus::InProgress, TicketStatus::Completed, true];
    }

    private function user(int $id, array $roles): User
    {
        $user = new User;
        $user->id = $id;
        $user->setRelation('roles', new Collection(array_map(fn ($role) => new Role(['name' => $role]), $roles)));

        return $user;
    }

    private function ticket(TicketStatus $status, ?int $assigneeId): Ticket
    {
        return new Ticket(['requester_id' => 1, 'assignee_id' => $assigneeId, 'status' => $status]);
    }
}
