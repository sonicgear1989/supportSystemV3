<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class UpdateCustomer
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Customer $customer, array $input): Customer
    {
        Gate::forUser($actor)->authorize('update', $customer);

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'group_id' => ['nullable', Rule::exists('customer_groups', 'id')->where('is_active', true)],
            'address' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:80'],
            'preferred_handler_id' => ['nullable', Rule::exists('users', 'id')->where('is_active', true)],
            'suspension_message' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['required', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($actor, $customer, $data): Customer {
            $old = $customer->only(array_keys($data));
            $customer->update($data);
            ($this->recordAudit)($actor, 'customer.updated', $customer, $old, $customer->only(array_keys($data)));

            return $customer->refresh();
        });
    }
}
