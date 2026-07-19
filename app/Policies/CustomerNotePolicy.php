<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\User;

class CustomerNotePolicy
{
    public function before(User $user): ?bool
    {
        return $user->isActive() ? null : false;
    }

    public function view(User $user, CustomerNote $note): bool
    {
        return Customer::query()->visibleTo($user)->whereKey($note->customer_id)->exists();
    }

    public function update(User $user, CustomerNote $note): bool
    {
        return $user->canManage() || $note->created_by === $user->getKey();
    }

    public function delete(User $user, CustomerNote $note): bool
    {
        return $user->canManage() || $note->created_by === $user->getKey();
    }
}
