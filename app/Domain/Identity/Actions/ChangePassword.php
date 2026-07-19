<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final readonly class ChangePassword
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RevokeUserSessions $revokeUserSessions,
    ) {}

    /** @param array{current_password?: mixed, password?: mixed, password_confirmation?: mixed} $input */
    public function __invoke(User $actor, User $user, array $input, ?string $currentSessionId = null): void
    {
        Gate::forUser($actor)->authorize('updateProfile', $user);

        $data = Validator::make($input, [
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        DB::transaction(function () use ($actor, $user, $data, $currentSessionId): void {
            $user->forceFill([
                'password' => Hash::make($data['password']),
                'legacy_password_hash' => null,
                'legacy_password_upgraded_at' => now(),
            ])->save();
            ($this->revokeUserSessions)($user, $currentSessionId);
            ($this->recordAudit)($actor, 'identity.password_changed', $user);
        });
    }
}
