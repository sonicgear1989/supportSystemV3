<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Role;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class UpdateUserAccount
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, User $user, array $input): User
    {
        Gate::forUser($actor)->authorize('update', $user);

        $data = Validator::make($input, [
            'username' => ['required', 'string', 'max:80', 'alpha_dash:ascii', 'unique:users,username,'.$user->getKey()],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255', 'unique:users,email,'.$user->getKey()],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['required', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($actor, $user, $data): User {
            /** @var User $lockedUser */
            $lockedUser = User::withTrashed()->lockForUpdate()->findOrFail($user->getKey());
            Gate::forUser($actor)->authorize('update', $lockedUser);

            if ($actor->is($lockedUser) && $data['is_active'] === false) {
                Gate::forUser($actor)->authorize('deactivate', $lockedUser);
            }

            $removesActiveAdmin = $lockedUser->isActive()
                && $lockedUser->role === Role::Admin
                && ($data['is_active'] === false || $data['role'] !== Role::Admin->value);

            if ($removesActiveAdmin) {
                $activeAdminIds = User::query()
                    ->where('role', Role::Admin->value)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                if (count($activeAdminIds) <= 1) {
                    throw ValidationException::withMessages([
                        'role' => 'At least one active administrator must remain.',
                    ]);
                }
            }

            $old = $lockedUser->only(array_keys($data));
            $lockedUser->update($data);
            ($this->recordAudit)($actor, 'identity.user_updated', $lockedUser, $old, $lockedUser->only(array_keys($data)));

            return $lockedUser->refresh();
        });
    }
}
