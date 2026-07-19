<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Login;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_sign_in_with_username(): void
    {
        $user = User::factory()->create([
            'username' => 'nora',
            'password' => 'correct-password',
        ]);

        Livewire::test(Login::class)
            ->set('username', 'nora')
            ->set('password', 'correct-password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->getKey(),
            'action' => 'identity.signed_in',
            'auditable_id' => $user->getKey(),
        ]);
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        User::factory()->inactive()->create([
            'username' => 'archived-user',
            'password' => 'correct-password',
        ]);

        Livewire::test(Login::class)
            ->set('username', 'archived-user')
            ->set('password', 'correct-password')
            ->call('authenticate')
            ->assertHasErrors(['username']);

        $this->assertGuest();
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_legacy_password_is_upgraded_after_a_successful_sign_in(): void
    {
        $user = User::factory()->create([
            'username' => 'legacy-user',
            'password' => 'unrelated-random-password',
            'legacy_password_hash' => md5('existing-password'),
        ]);

        Livewire::test(Login::class)
            ->set('username', 'legacy-user')
            ->set('password', 'existing-password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->legacy_password_hash);
        $this->assertNotNull($user->legacy_password_upgraded_at);
        $this->assertTrue(Hash::check('existing-password', $user->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.legacy_password_upgraded']);
    }

    public function test_an_upgraded_legacy_password_cannot_be_reused_even_if_its_md5_hash_remains(): void
    {
        $user = User::factory()->create([
            'username' => 'upgraded-legacy-user',
            'password' => 'current-modern-password',
            'legacy_password_hash' => md5('retired-password'),
            'legacy_password_upgraded_at' => now()->subDay(),
        ]);

        Livewire::test(Login::class)
            ->set('username', 'upgraded-legacy-user')
            ->set('password', 'retired-password')
            ->call('authenticate')
            ->assertHasErrors(['username']);

        $this->assertGuest();
        $this->assertTrue(Hash::check('current-modern-password', $user->fresh()->password));
        $this->assertDatabaseMissing('audit_logs', [
            'actor_id' => $user->getKey(),
            'action' => 'identity.legacy_password_upgraded',
        ]);
    }
}
