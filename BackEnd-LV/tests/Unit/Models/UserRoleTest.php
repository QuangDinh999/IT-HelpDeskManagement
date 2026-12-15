<?php

namespace Tests\Unit\Models;

use App\Models\Role;
use App\Models\RoleName;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserRoleTest extends TestCase
{
    #[DataProvider('roleSets')]
    public function test_support_requests_and_chatbot_follow_role_precedence(array $roles, bool $allowed): void
    {
        $user = new User;
        $user->setRelation('roles', new Collection(array_map(fn ($name) => new Role(['name' => $name]), $roles)));

        self::assertSame($allowed, $user->canRequestSupport());
        self::assertSame(in_array('TECHNICIAN', $roles, true), $user->hasRole(RoleName::Technician));
        self::assertSame(in_array('ADMIN', $roles, true), $user->hasRole(RoleName::Admin));
    }

    public static function roleSets(): iterable
    {
        yield 'employee' => [['EMPLOYEE'], true];
        yield 'technician' => [['TECHNICIAN'], false];
        yield 'technician also employee' => [['TECHNICIAN', 'EMPLOYEE'], false];
        yield 'admin' => [['ADMIN'], true];
        yield 'admin also technician' => [['TECHNICIAN', 'ADMIN'], true];
    }
}
