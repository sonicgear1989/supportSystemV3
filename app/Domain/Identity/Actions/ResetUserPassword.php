<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final readonly class ResetUserPassword
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RevokeUserSessions $revokeUserSessions,
    ) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, User $user, array $input): void
    {
        Gate::forUser($actor)->authorize('update', $user);
        $data = Validator::make($input, [
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        DB::transaction(function () use ($actor, $user, $data): void {
            $user->forceFill([
                'password' => $data['password'],
                'legacy_password_hash' => null,
                'legacy_password_upgraded_at' => now(),
            ])->save();
            ($this->revokeUserSessions)($user);
            ($this->recordAudit)($actor, 'identity.password_reset', $user);
        });
    }
}
