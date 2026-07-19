<?php

namespace App\Policies;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\JobSheet;
use App\Models\User;

class JobSheetPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->active($user);
    }

    public function view(User $user, JobSheet $job): bool
    {
        return $this->active($user)
            && ! $job->trashed()
            && JobSheet::query()->visibleTo($user)->whereKey($job->getKey())->exists();
    }

    public function create(User $user): bool
    {
        return $this->active($user);
    }

    public function manageAssignments(User $user): bool
    {
        return $this->active($user) && $user->canManage();
    }

    public function update(User $user, JobSheet $job): bool
    {
        return $this->active($user)
            && $job->status === JobStatus::Active
            && ($user->canManage() || $job->engineer_id === $user->getKey());
    }

    public function linkCases(User $user, JobSheet $job): bool
    {
        return $this->update($user, $job);
    }

    public function manageTimer(User $user, JobSheet $job): bool
    {
        return $this->update($user, $job);
    }

    public function forceStopTimer(User $user, JobSheet $job): bool
    {
        return $this->active($user)
            && $user->canManage()
            && ! $job->status->isTerminal();
    }

    public function requestAcceptance(User $user, JobSheet $job): bool
    {
        return $this->update($user, $job);
    }

    public function accept(User $user, JobSheet $job): bool
    {
        return $this->active($user)
            && in_array($this->role($user), ['ADM', 'MNG'], true)
            && $job->status === JobStatus::PendingAcceptance;
    }

    public function withdrawAcceptance(User $user, JobSheet $job): bool
    {
        return $this->active($user)
            && $job->status === JobStatus::PendingAcceptance
            && ($user->canManage()
                || $job->engineer_id === $user->getKey()
                || $job->acceptance_requested_by === $user->getKey());
    }

    public function cancel(User $user, JobSheet $job): bool
    {
        return $this->active($user)
            && in_array($this->role($user), ['ADM', 'MNG'], true)
            && $job->status === JobStatus::Active;
    }

    public function delete(User $user, JobSheet $job): bool
    {
        return $this->active($user) && $user->canManage();
    }

    public function restore(User $user, JobSheet $job): bool
    {
        return $this->active($user) && $user->isAdmin();
    }

    private function active(User $user): bool
    {
        return $user->isActive();
    }

    private function role(User $user): string
    {
        return $user->role->value;
    }
}
