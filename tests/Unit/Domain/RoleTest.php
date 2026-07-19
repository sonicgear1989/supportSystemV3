<?php

namespace Tests\Unit\Domain;

use App\Domain\Identity\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RoleTest extends TestCase
{
    /** @return iterable<string, array{Role, bool, bool}> */
    public static function roleCapabilities(): iterable
    {
        yield 'admin' => [Role::Admin, true, true];
        yield 'manager' => [Role::Manager, true, false];
        yield 'engineer' => [Role::Engineer, false, false];
    }

    #[DataProvider('roleCapabilities')]
    public function test_role_capabilities_are_fixed(Role $role, bool $canManage, bool $canAdminister): void
    {
        $this->assertSame($canManage, $role->canManage());
        $this->assertSame($canAdminister, $role->canAdminister());
    }
}
