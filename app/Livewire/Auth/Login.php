<?php

namespace App\Livewire\Auth;

use App\Domain\Identity\LoginSecurity;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $username = '';

    public string $password = '';

    public bool $remember = false;

    public function authenticate(RecordAudit $recordAudit, LoginSecurity $loginSecurity): mixed
    {
        $credentials = $this->validate([
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $ipAddress = request()->ip();
        $blocked = $loginSecurity->activeBlockFor($ipAddress);
        if ($blocked) {
            $loginSecurity->recordBlockedAttempt($credentials['username'], $ipAddress, request()->userAgent());
            $until = $blocked->blocked_until
                ? $blocked->blocked_until->timezone((string) config('app.display_timezone'))->format('d M Y, h:i A')
                : 'later';

            throw ValidationException::withMessages([
                'username' => "Sign-in from this IP is blocked until {$until}.",
            ]);
        }

        $key = Str::transliterate(Str::lower($this->username).'|'.$ipAddress);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'username' => "Too many sign-in attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $authenticated = Auth::attempt([
            'username' => $credentials['username'],
            'password' => $credentials['password'],
            'is_active' => true,
        ], $credentials['remember']);

        if (! $authenticated) {
            $legacyUser = User::query()
                ->where('username', $credentials['username'])
                ->where('is_active', true)
                ->whereNotNull('legacy_password_hash')
                ->whereNull('legacy_password_upgraded_at')
                ->first();

            if ($legacyUser && hash_equals(strtolower($legacyUser->legacy_password_hash), md5($credentials['password']))) {
                $legacyUser->forceFill([
                    'password' => $credentials['password'],
                    'legacy_password_hash' => null,
                    'legacy_password_upgraded_at' => now(),
                ])->save();
                Auth::login($legacyUser, $credentials['remember']);
                $recordAudit($legacyUser, 'identity.legacy_password_upgraded', $legacyUser);
                $authenticated = true;
            }
        }

        if (! $authenticated) {
            RateLimiter::hit($key, 60);
            $state = $loginSecurity->recordFailure(
                $credentials['username'],
                $ipAddress,
                request()->userAgent(),
            );

            if ($state->isBlocked()) {
                $until = $state->blocked_until
                    ? $state->blocked_until->timezone((string) config('app.display_timezone'))->format('d M Y, h:i A')
                    : 'later';

                throw ValidationException::withMessages([
                    'username' => "Too many failed sign-in attempts. This IP is blocked until {$until}.",
                ]);
            }

            throw ValidationException::withMessages([
                'username' => 'These credentials do not match an active account.',
            ]);
        }

        RateLimiter::clear($key);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        /** @var User $user */
        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();
        $recordAudit($user, 'identity.signed_in', $user);

        return redirect()->intended('/');
    }

    public function render(): mixed
    {
        return view('livewire.auth.login')->layout('layouts.guest', ['title' => 'Sign in']);
    }
}
