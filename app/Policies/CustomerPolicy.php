<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isActive() ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Customer $customer): bool
    {
        return Customer::query()->visibleTo($user)->whereKey($customer->getKey())->exists();
    }

    public function create(User $user): bool
    {
        return $user->canManage();
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->canManage();
    }

    public function archive(User $user, Customer $customer): bool
    {
        return $user->canManage();
    }

    public function manageContacts(User $user, Customer $customer): bool
    {
        return $user->canManage();
    }

    public function addNote(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer);
    }

    public function manageCoverage(User $user, Customer $customer): bool
    {
        return $user->canManage();
    }
}
