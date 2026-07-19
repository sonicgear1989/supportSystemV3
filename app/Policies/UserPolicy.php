<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isActive() ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $subject): bool
    {
        return $user->isAdmin() || $user->is($subject);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $subject): bool
    {
        return $user->isAdmin();
    }

    public function updateProfile(User $user, User $subject): bool
    {
        return $user->is($subject);
    }

    public function deactivate(User $user, User $subject): bool
    {
        return $user->isAdmin() && ! $user->is($subject);
    }
}
