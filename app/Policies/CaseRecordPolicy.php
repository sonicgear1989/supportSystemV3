<?php

namespace App\Policies;

use App\Models\CaseRecord;
use App\Models\User;

class CaseRecordPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isActive() ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, CaseRecord $case): bool
    {
        return CaseRecord::query()->visibleTo($user)->whereKey($case->getKey())->exists();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, CaseRecord $case): bool
    {
        return $user->canManage() || $case->handler_id === $user->getKey();
    }

    public function transition(User $user, CaseRecord $case): bool
    {
        return $this->update($user, $case);
    }

    public function reassign(User $user, CaseRecord $case): bool
    {
        return $user->canManage();
    }

    public function manageAssignments(User $user): bool
    {
        return $user->canManage();
    }

    public function addActivity(User $user, CaseRecord $case): bool
    {
        return $this->update($user, $case);
    }

    public function follow(User $user, CaseRecord $case): bool
    {
        return $this->view($user, $case);
    }

    public function delete(User $user, CaseRecord $case): bool
    {
        return $user->canManage();
    }

    public function restore(User $user, CaseRecord $case): bool
    {
        return $user->isAdmin();
    }
}
