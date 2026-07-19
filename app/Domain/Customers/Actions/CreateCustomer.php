<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class CreateCustomer
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, array $input): Customer
    {
        Gate::forUser($actor)->authorize('create', Customer::class);
        $data = $this->validate($input);
        $data['is_active'] ??= true;

        return DB::transaction(function () use ($actor, $data): Customer {
            $customer = Customer::query()->create($data);
            ($this->recordAudit)($actor, 'customer.created', $customer, [], $customer->only(array_keys($data)));

            return $customer;
        });
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        return Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'group_id' => ['nullable', Rule::exists('customer_groups', 'id')->where('is_active', true)],
            'address' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:80'],
            'preferred_handler_id' => ['nullable', Rule::exists('users', 'id')->where('is_active', true)],
            'suspension_message' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ])->validate();
    }
}
