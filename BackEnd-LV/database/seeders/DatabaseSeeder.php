<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Department;
use App\Models\Role;
use App\Models\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach ([
                'IT' => 'Công nghệ thông tin', 'HR' => 'Nhân sự', 'ACC' => 'Kế toán', 'SALES' => 'Kinh doanh',
            ] as $code => $name) {
                Department::firstOrCreate(['code' => $code], ['name' => $name]);
            }

            foreach ([
                'HARDWARE' => 'Phần cứng', 'SOFTWARE' => 'Phần mềm', 'NETWORK' => 'Mạng',
                'ACCOUNT' => 'Tài khoản', 'EMAIL' => 'Email', 'PRINTER' => 'Máy in',
            ] as $code => $name) {
                Category::firstOrCreate(['code' => $code], ['name' => $name]);
            }

            foreach ([
                RoleName::Employee->value => 'Nhân viên',
                RoleName::Technician->value => 'Kỹ thuật viên',
                RoleName::Admin->value => 'Quản trị viên',
            ] as $name => $description) {
                Role::firstOrCreate(['name' => $name], ['description' => $description]);
            }

            $password = config('helpdesk.admin_password');
            if (blank($password)) {
                return;
            }

            $existing = User::where('username', 'admin')->first();
            if ($existing) {
                if (! $existing->hasRole(RoleName::Admin)) {
                    throw new RuntimeException('Username admin is already used by an account without the ADMIN role.');
                }

                return;
            }

            if (! is_string($password) || mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
                throw new RuntimeException('HELPDESK_ADMIN_PASSWORD must have at least 8 characters and at most 72 bytes.');
            }

            $admin = User::create([
                'username' => 'admin',
                'email' => 'admin@helpdesk.local',
                'full_name' => 'Quản trị viên Helpdesk',
                'password_hash' => Hash::make($password),
                'department_id' => Department::where('code', 'IT')->firstOrFail()->id,
            ]);

            $admin->roles()->attach(Role::where('name', RoleName::Admin->value)->firstOrFail());
        });
    }
}
