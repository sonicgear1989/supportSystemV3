<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Role;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final readonly class CreateUser
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, array $input): User
    {
        Gate::forUser($actor)->authorize('create', User::class);

        $data = Validator::make($input, [
            'username' => ['required', 'string', 'max:80', 'alpha_dash:ascii', 'unique:users,username'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        return DB::transaction(function () use ($actor, $data): User {
            $user = User::query()->create([...$data, 'is_active' => true]);
            ($this->recordAudit)($actor, 'identity.user_created', $user, [], $user->only([
                'username', 'name', 'email', 'role', 'is_active',
            ]));

            return $user;
        });
    }
}
