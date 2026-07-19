<?php

namespace App\Policies;

use App\Models\LoginIpState;
use App\Models\User;

class LoginIpStatePolicy
{
    public function before(User $user): ?bool
    {
        return $user->isActive() ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, LoginIpState $state): bool
    {
        return $user->isAdmin();
    }
}
