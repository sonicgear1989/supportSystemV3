<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\Actions\CreateUser;
use App\Domain\Identity\Actions\ResetUserPassword;
use App\Domain\Identity\Actions\UpdateUserAccount;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_create_fixed_role_account(): void
    {
        $admin = User::factory()->admin()->create();

        $engineer = app(CreateUser::class)($admin, [
            'username' => 'eng-two',
            'name' => 'Engineer Two',
            'email' => null,
            'role' => Role::Engineer->value,
            'password' => 'StrongPassword2026',
        ]);

        $this->assertSame(Role::Engineer, $engineer->role);
        $this->assertTrue($engineer->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'identity.user_created',
            'auditable_id' => $engineer->getKey(),
        ]);

        $this->expectException(AuthorizationException::class);
        app(CreateUser::class)($engineer, [
            'username' => 'forbidden',
            'name' => 'Forbidden',
            'role' => Role::Admin->value,
            'password' => 'StrongPassword2026',
        ]);
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(AuthorizationException::class);
        app(UpdateUserAccount::class)($admin, $admin, [
            'username' => $admin->username,
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => Role::Admin->value,
            'is_active' => false,
        ]);
    }

    public function test_the_last_active_admin_cannot_demote_their_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->inactive()->create();

        try {
            app(UpdateUserAccount::class)($admin, $admin, [
                'username' => $admin->username,
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => Role::Manager->value,
                'is_active' => true,
            ]);

            $this->fail('The last active administrator should not be demoted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $admin->refresh();
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'identity.user_updated',
        ]);
    }

    public function test_an_admin_can_be_demoted_when_another_active_admin_remains(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $updated = app(UpdateUserAccount::class)($admin, $admin, [
            'username' => $admin->username,
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => Role::Manager->value,
            'is_active' => true,
        ]);

        $this->assertSame(Role::Manager, $updated->role);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'identity.user_updated',
            'auditable_id' => $admin->getKey(),
        ]);
    }

    public function test_password_reset_revokes_database_sessions_and_legacy_credentials(): void
    {
        config(['session.driver' => 'database']);

        $admin = User::factory()->admin()->create();
        $user = User::factory()->create([
            'legacy_password_hash' => md5('retired-password'),
            'legacy_password_upgraded_at' => null,
            'remember_token' => 'known-remember-token',
        ]);

        foreach (['target-session-one', 'target-session-two'] as $sessionId) {
            $this->insertSession($sessionId, $user);
        }
        $this->insertSession('admin-session', $admin);

        app(ResetUserPassword::class)($admin, $user, [
            'password' => 'ReplacementPassword2026',
        ]);

        $user->refresh();
        $this->assertTrue(Hash::check('ReplacementPassword2026', $user->password));
        $this->assertNull($user->legacy_password_hash);
        $this->assertNotNull($user->legacy_password_upgraded_at);
        $this->assertNotSame('known-remember-token', $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->getKey()]);
        $this->assertDatabaseHas('sessions', [
            'id' => 'admin-session',
            'user_id' => $admin->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->getKey(),
            'action' => 'identity.password_reset',
            'auditable_id' => $user->getKey(),
        ]);
    }

    private function insertSession(string $id, User $user): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }
}
