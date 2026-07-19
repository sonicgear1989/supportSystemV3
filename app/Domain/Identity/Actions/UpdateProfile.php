<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\User;
use App\Support\ProfileAvatars;
use App\Support\ProfileWallpapers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class UpdateProfile
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array{name?: mixed, email?: mixed, avatar?: mixed, wallpaper?: mixed} $input */
    public function __invoke(User $actor, User $user, array $input): User
    {
        Gate::forUser($actor)->authorize('updateProfile', $user);

        $data = Validator::make($input, [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:255', 'unique:users,email,'.$user->getKey()],
            'avatar' => ['sometimes', 'nullable', 'string', Rule::in(ProfileAvatars::keys())],
            'wallpaper' => ['sometimes', 'required', 'string', Rule::in(ProfileWallpapers::keys())],
        ])->validate();

        return DB::transaction(function () use ($actor, $user, $data): User {
            $old = $user->only(['name', 'email', 'avatar', 'wallpaper']);
            $user->update($data);
            ($this->recordAudit)($actor, 'identity.profile_updated', $user, $old, $user->only(['name', 'email', 'avatar', 'wallpaper']));

            return $user->refresh();
        });
    }
}
