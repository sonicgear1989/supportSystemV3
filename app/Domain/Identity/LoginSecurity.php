<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Enums\Role;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\LoginAttempt;
use App\Models\LoginIpState;
use App\Models\User;
use App\Notifications\SuspiciousLoginActivityNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class LoginSecurity
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function activeBlockFor(string $ipAddress): ?LoginIpState
    {
        $ipAddress = $this->normalizeIp($ipAddress);

        return LoginIpState::query()
            ->where('ip_address', $ipAddress)
            ->whereNull('released_at')
            ->where('blocked_until', '>', now())
            ->first();
    }

    public function recordBlockedAttempt(string $username, string $ipAddress, ?string $userAgent): LoginAttempt
    {
        return $this->recordAttempt($username, $ipAddress, $userAgent, 'blocked_ip');
    }

    public function recordFailure(string $username, string $ipAddress, ?string $userAgent): LoginIpState
    {
        $ipAddress = $this->normalizeIp($ipAddress);
        $username = $this->normalizeUsername($username);
        $this->recordAttempt($username, $ipAddress, $userAgent, 'invalid_credentials');
        $this->ensureStateExists($ipAddress);

        $now = CarbonImmutable::now();
        $windowMinutes = max(1, (int) config('login-security.attempt_window_minutes', 15));
        $alertAfter = max(1, (int) config('login-security.alert_after_failures', 3));
        $blockAfter = max($alertAfter, (int) config('login-security.block_after_failures', 5));
        $blockHours = max(1, (int) config('login-security.block_hours', 24));

        /** @var array{state: LoginIpState, alert: bool, blocked: bool} $result */
        $result = DB::transaction(function () use ($ipAddress, $now, $windowMinutes, $alertAfter, $blockAfter, $blockHours): array {
            $state = LoginIpState::query()->where('ip_address', $ipAddress)->lockForUpdate()->firstOrFail();
            $windowExpired = $state->window_started_at === null
                || $state->window_started_at->lte($now->subMinutes($windowMinutes));

            if ($windowExpired) {
                $state->forceFill([
                    'failure_count' => 0,
                    'window_started_at' => $now,
                    'alerted_at' => null,
                ]);
            }

            $failureCount = $state->failure_count + 1;
            $shouldAlert = $failureCount >= $alertAfter && $state->alerted_at === null;
            $shouldBlock = $failureCount >= $blockAfter && ! $state->isBlocked($now);

            $changes = ['failure_count' => $failureCount];
            if ($shouldAlert) {
                $changes['alerted_at'] = $now;
            }
            if ($shouldBlock) {
                $changes += [
                    'blocked_at' => $now,
                    'blocked_until' => $now->addHours($blockHours),
                    'block_source' => 'automatic',
                    'block_reason' => "{$failureCount} failed sign-in attempts within {$windowMinutes} minutes.",
                    'blocked_by' => null,
                    'released_at' => null,
                    'released_by' => null,
                    'release_reason' => null,
                ];
            }

            $state->forceFill($changes)->save();

            return ['state' => $state->fresh() ?? $state, 'alert' => $shouldAlert, 'blocked' => $shouldBlock];
        });

        if ($result['alert']) {
            $admins = User::query()
                ->active()
                ->where('role', Role::Admin->value)
                ->get();

            Notification::send($admins, new SuspiciousLoginActivityNotification(
                ipAddress: $ipAddress,
                attemptedUsername: $username,
                failureCount: $result['state']->failure_count,
                windowMinutes: $windowMinutes,
                url: route('settings.login-security', absolute: false),
            ));
        }

        if ($result['blocked']) {
            ($this->recordAudit)(
                null,
                'identity.ip_blocked_automatic',
                $result['state'],
                [],
                [
                    'ip_address' => $ipAddress,
                    'blocked_until' => $result['state']->blocked_until?->toIso8601String(),
                ],
                ['failure_count' => $result['state']->failure_count, 'attempted_username' => $username],
            );
        }

        return $result['state'];
    }

    public function blockManually(User $actor, string $ipAddress, string $reason): LoginIpState
    {
        Gate::forUser($actor)->authorize('create', LoginIpState::class);

        $validated = Validator::make([
            'ip_address' => $ipAddress,
            'reason' => $reason,
        ], [
            'ip_address' => ['required', 'ip'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ])->validate();

        $ipAddress = $this->normalizeIp($validated['ip_address']);
        $reason = trim($validated['reason']);
        $this->ensureStateExists($ipAddress);
        $now = CarbonImmutable::now();
        $blockHours = max(1, (int) config('login-security.block_hours', 24));

        $state = DB::transaction(function () use ($actor, $ipAddress, $reason, $now, $blockHours): LoginIpState {
            $state = LoginIpState::query()->where('ip_address', $ipAddress)->lockForUpdate()->firstOrFail();
            $state->forceFill([
                'blocked_at' => $now,
                'blocked_until' => $now->addHours($blockHours),
                'block_source' => 'manual',
                'block_reason' => $reason,
                'blocked_by' => $actor->getKey(),
                'released_at' => null,
                'released_by' => null,
                'release_reason' => null,
            ])->save();

            return $state->fresh() ?? $state;
        });

        ($this->recordAudit)(
            $actor,
            'identity.ip_blocked_manual',
            $state,
            [],
            ['ip_address' => $ipAddress, 'blocked_until' => $state->blocked_until?->toIso8601String(), 'reason' => $reason],
        );

        return $state;
    }

    public function release(User $actor, LoginIpState $state, ?string $reason = null): LoginIpState
    {
        Gate::forUser($actor)->authorize('update', $state);
        $reason = filled($reason) ? trim((string) $reason) : null;
        Validator::make(['reason' => $reason], ['reason' => ['nullable', 'string', 'max:500']])->validate();

        $released = DB::transaction(function () use ($actor, $state, $reason): LoginIpState {
            $locked = LoginIpState::query()->lockForUpdate()->findOrFail($state->getKey());
            Gate::forUser($actor)->authorize('update', $locked);
            if (! $locked->isBlocked()) {
                throw ValidationException::withMessages([
                    'releaseReason' => 'This IP block is no longer active.',
                ]);
            }
            $locked->forceFill([
                'released_at' => now(),
                'released_by' => $actor->getKey(),
                'release_reason' => $reason,
            ])->save();

            return $locked->fresh() ?? $locked;
        });

        ($this->recordAudit)(
            $actor,
            'identity.ip_block_released',
            $released,
            ['blocked_until' => $state->blocked_until?->toIso8601String()],
            ['released_at' => $released->released_at?->toIso8601String(), 'reason' => $reason],
        );

        return $released;
    }

    private function recordAttempt(string $username, string $ipAddress, ?string $userAgent, string $reason): LoginAttempt
    {
        return LoginAttempt::query()->create([
            'ip_address' => $this->normalizeIp($ipAddress),
            'attempted_username' => $this->normalizeUsername($username),
            'failure_reason' => $reason,
            'user_agent' => filled($userAgent) ? Str::limit((string) $userAgent, 2000, '') : null,
        ]);
    }

    private function ensureStateExists(string $ipAddress): void
    {
        DB::table('login_ip_states')->insertOrIgnore([
            'public_id' => (string) Str::ulid(),
            'ip_address' => $ipAddress,
            'failure_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function normalizeIp(string $ipAddress): string
    {
        $packed = @inet_pton(trim($ipAddress));

        if ($packed === false) {
            throw new \InvalidArgumentException('A valid IP address is required.');
        }

        return (string) inet_ntop($packed);
    }

    private function normalizeUsername(string $username): string
    {
        return Str::limit(Str::lower(trim($username)), 80, '');
    }
}
