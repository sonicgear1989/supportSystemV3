<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;

class ContactPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isActive() ? null : false;
    }

    public function view(User $user, Contact $contact): bool
    {
        return Customer::query()->visibleTo($user)->whereKey($contact->customer_id)->exists();
    }

    public function update(User $user, Contact $contact): bool
    {
        return $user->canManage();
    }

    public function archive(User $user, Contact $contact): bool
    {
        return $user->canManage();
    }
}
