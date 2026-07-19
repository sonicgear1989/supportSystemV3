<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\LoginSecurity;
use App\Livewire\Auth\Login;
use App\Livewire\Settings\LoginSecurity as LoginSecuritySettings;
use App\Models\LoginAttempt;
use App\Models\LoginIpState;
use App\Models\User;
use App\Notifications\SuspiciousLoginActivityNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_login_records_the_username_ip_and_failure_reason(): void
    {
        Livewire::test(Login::class)
            ->set('username', 'Missing-User')
            ->set('password', 'wrong-password')
            ->call('authenticate')
            ->assertHasErrors('username');

        $this->assertDatabaseHas('login_attempts', [
            'attempted_username' => 'missing-user',
            'ip_address' => '127.0.0.1',
            'failure_reason' => 'invalid_credentials',
        ]);
        $this->assertDatabaseHas('login_ip_states', [
            'ip_address' => '127.0.0.1',
            'failure_count' => 1,
        ]);
    }

    public function test_third_failure_alerts_admins_and_fifth_failure_blocks_the_ip_for_24_hours(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create(['email' => 'security-admin@example.test']);
        $manager = User::factory()->manager()->create(['email' => 'manager@example.test']);

        foreach (range(1, 5) as $attempt) {
            Livewire::test(Login::class)
                ->set('username', 'target-account')
                ->set('password', "wrong-password-{$attempt}")
                ->call('authenticate')
                ->assertHasErrors('username');
        }

        Notification::assertSentTo(
            $admin,
            SuspiciousLoginActivityNotification::class,
            fn (SuspiciousLoginActivityNotification $notification): bool => $notification->failureCount === 3
                && $notification->ipAddress === '127.0.0.1',
        );
        $this->assertCount(1, Notification::sent($admin, SuspiciousLoginActivityNotification::class));
        Notification::assertNotSentTo($manager, SuspiciousLoginActivityNotification::class);

        $state = LoginIpState::query()->where('ip_address', '127.0.0.1')->firstOrFail();
        $this->assertSame(5, $state->failure_count);
        $this->assertTrue($state->isBlocked());
        $this->assertSame('automatic', $state->block_source);
        $this->assertTrue($state->blocked_until->between(now()->addHours(23)->addMinutes(59), now()->addHours(24)->addMinute()));
        $this->assertSame(5, LoginAttempt::query()->where('failure_reason', 'invalid_credentials')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.ip_blocked_automatic']);

        Livewire::test(Login::class)
            ->set('username', 'target-account')
            ->set('password', 'still-wrong')
            ->call('authenticate')
            ->assertHasErrors('username');

        $this->assertSame(5, $state->fresh()->failure_count);
        $this->assertDatabaseHas('login_attempts', [
            'ip_address' => '127.0.0.1',
            'failure_reason' => 'blocked_ip',
        ]);
    }

    public function test_admin_can_manually_block_and_release_an_ip(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);
        $component = Livewire::test(LoginSecuritySettings::class)
            ->set('manualIp', '203.0.113.25')
            ->set('manualReason', 'Repeated scanning against the sign-in endpoint.')
            ->call('blockIp')
            ->assertHasNoErrors();

        $state = LoginIpState::query()->where('ip_address', '203.0.113.25')->firstOrFail();
        $this->assertTrue($state->isBlocked());
        $this->assertSame('manual', $state->block_source);
        $this->assertSame($admin->getKey(), $state->blocked_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.ip_blocked_manual']);

        $component
            ->call('reviewRelease', $state->getKey())
            ->set('releaseReason', 'Confirmed office gateway.')
            ->call('releaseIp')
            ->assertHasNoErrors();

        $state->refresh();
        $this->assertFalse($state->isBlocked());
        $this->assertSame($admin->getKey(), $state->released_by);
        $this->assertSame('Confirmed office gateway.', $state->release_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.ip_block_released']);
    }

    public function test_manual_block_expires_after_24_hours(): void
    {
        $admin = User::factory()->admin()->create();
        $security = app(LoginSecurity::class);
        $state = $security->blockManually($admin, '2001:db8::8', 'Temporary IPv6 block.');

        $this->assertNotNull($security->activeBlockFor('2001:db8:0:0:0:0:0:8'));

        $this->travel(24)->hours();
        $this->travel(1)->second();

        $this->assertNull($security->activeBlockFor($state->ip_address));
    }

    public function test_manager_cannot_open_login_security_settings(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager);
        Livewire::test(LoginSecuritySettings::class)->assertForbidden();
    }
}
