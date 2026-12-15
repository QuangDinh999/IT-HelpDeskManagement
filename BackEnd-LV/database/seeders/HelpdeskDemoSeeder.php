<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Department;
use App\Models\Role;
use App\Models\RoleName;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\TicketChanges;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HelpdeskDemoSeeder extends Seeder
{
    public function run(TicketChanges $changes): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo accounts can only be seeded in a local or testing environment.');
        }

        DB::transaction(function () use ($changes): void {
            $employee = $this->account('demo.employee', 'Nguyễn Minh Anh (Demo)', 'ACC', RoleName::Employee);
            $technician = $this->account('demo.technician', 'Trần Minh An (Demo)', 'IT', RoleName::Technician);
            $admin = $this->account('demo.admin', 'Lê Thu Hà (Demo)', 'IT', RoleName::Admin);

            foreach ([
                ['demo.technician02', 'Phạm Hoàng Nam (Demo)', 'IT', RoleName::Technician],
                ['demo.technician03', 'Nguyễn Đức Huy (Demo)', 'IT', RoleName::Technician],
                ['demo.technician04', 'Đỗ Tuấn Kiệt (Demo)', 'IT', RoleName::Technician],
                ['demo.employee02', 'Trần Ngọc Mai (Demo)', 'HR', RoleName::Employee],
                ['demo.employee03', 'Lê Hoài An (Demo)', 'HR', RoleName::Employee],
                ['demo.employee04', 'Phạm Thu Trang (Demo)', 'ACC', RoleName::Employee],
                ['demo.employee05', 'Đặng Quang Minh (Demo)', 'ACC', RoleName::Employee],
                ['demo.employee06', 'Vũ Hải Yến (Demo)', 'SALES', RoleName::Employee],
                ['demo.employee07', 'Bùi Quốc Bảo (Demo)', 'SALES', RoleName::Employee],
            ] as [$username, $name, $department, $role]) {
                $this->account($username, $name, $department, $role);
            }

            $scenarios = [
                ['DEMO-01', 'Không kết nối được VPN', 'Máy tính báo lỗi VPN-809 khi kết nối để làm việc từ xa.', 'NETWORK', TicketPriority::High, TicketStatus::New],
                ['DEMO-02', 'Wi-Fi phòng họp mất kết nối', 'Máy tính thấy mạng Wi-Fi nhưng không truy cập được Internet.', 'NETWORK', TicketPriority::Medium, TicketStatus::New],
                ['DEMO-03', 'Máy in tầng 2 báo kẹt giấy', 'Máy in dừng giữa chừng và hiển thị lỗi kẹt giấy ở khay số 2.', 'PRINTER', TicketPriority::Medium, TicketStatus::Assigned],
                ['DEMO-04', 'Không mở được phần mềm kế toán', 'Ứng dụng thoát ngay sau khi khởi động trên máy tính phòng Kế toán.', 'SOFTWARE', TicketPriority::High, TicketStatus::InProgress],
                ['DEMO-05', 'Email công ty không đồng bộ', 'Thư trên Outlook không cập nhật kể từ sáng nay.', 'EMAIL', TicketPriority::Medium, TicketStatus::WaitingForUser],
                ['DEMO-06', 'Không đăng nhập được tài khoản nội bộ', 'Cổng nhân sự báo lỗi khi đăng nhập bằng tài khoản công ty.', 'ACCOUNT', TicketPriority::High, TicketStatus::Completed],
                ['DEMO-07', 'Yêu cầu kiểm tra chuột không dây', 'Chuột mất kết nối sau khi chuyển sang một cổng USB khác.', 'HARDWARE', TicketPriority::Low, TicketStatus::Cancelled],
            ];

            foreach ($scenarios as [$code, $title, $description, $categoryCode, $priority, $status]) {
                $ticket = Ticket::where('ticket_code', $code)->first();
                if ($ticket && $ticket->requester_id !== $employee->id) {
                    throw new RuntimeException("Ticket code already belongs to another requester: {$code}.");
                }
                if ($ticket) {
                    continue;
                }

                $ticket = Ticket::create([
                    'ticket_code' => $code,
                    'requester_id' => $employee->id,
                    'category_id' => Category::where('code', $categoryCode)->firstOrFail()->id,
                    'title' => $title,
                    'description' => $description,
                    'priority' => $priority,
                    'status' => TicketStatus::New,
                ]);
                $changes->recordCreation($ticket, $employee);
                $this->advance($ticket, $status, $changes, $employee, $technician, $admin);
            }
        });
    }

    private function account(string $username, string $name, string $departmentCode, RoleName $role): User
    {
        $email = "{$username}@example.test";
        $user = User::where('username', $username)->lockForUpdate()->first();
        if ($user) {
            if ($user->email !== $email || ! $user->is_active || ! $user->hasRole($role) || $user->roles->count() !== 1) {
                throw new RuntimeException("Account {$username} is already in use or no longer matches the demo account.");
            }

            return $user;
        }

        $key = "HELPDESK_DEMO_{$role->value}_PASSWORD";
        $password = env($key);
        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException("Set {$key} to a password of at least 12 bytes before creating {$username}.");
        }

        $user = User::create([
            'username' => $username,
            'email' => $email,
            'full_name' => $name,
            'department_id' => Department::where('code', $departmentCode)->firstOrFail()->id,
            'password_hash' => User::hashPassword($password),
        ]);
        $user->roles()->attach(Role::where('name', $role->value)->firstOrFail()->id);

        return $user;
    }

    private function advance(Ticket $ticket, TicketStatus $status, TicketChanges $changes, User $employee, User $technician, User $admin): void
    {
        if ($status === TicketStatus::New) {
            return;
        }
        if ($status === TicketStatus::Cancelled) {
            $changes->status($ticket, $employee, TicketStatus::Cancelled, 'Chuột đã hoạt động sau khi cắm lại đầu thu.');

            return;
        }

        $changes->update($ticket, $admin, ['assignee_id' => $technician->id, 'status' => TicketStatus::Assigned]);
        if ($status === TicketStatus::Assigned) {
            return;
        }

        $changes->status($ticket, $technician, TicketStatus::InProgress);
        if ($status === TicketStatus::WaitingForUser) {
            $message = 'Bạn kiểm tra giúp Outlook có hiển thị mã lỗi nào khi bấm Gửi/Nhận không?';
            $this->respond($ticket, $technician, $message);
            $ticket->comments()->create([
                'author_id' => $technician->id,
                'content' => 'Thử kiểm tra cấu hình hồ sơ Outlook sau khi nhận được mã lỗi.',
                'is_internal' => true,
            ]);
            $changes->status($ticket, $technician, $status, $message);
        }
        if ($status === TicketStatus::Completed) {
            $message = 'Đã kiểm tra cấu hình tài khoản. Người dùng xác nhận đăng nhập thành công.';
            $this->respond($ticket, $technician, $message);
            $changes->status($ticket, $technician, $status, $message);
        }
    }

    private function respond(Ticket $ticket, User $technician, string $message): void
    {
        $comment = $ticket->comments()->create([
            'author_id' => $technician->id,
            'content' => $message,
            'is_internal' => false,
        ]);
        $ticket->update(['first_responded_at' => $comment->created_at]);
    }
}
