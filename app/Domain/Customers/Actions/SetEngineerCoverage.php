<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\Customer;
use App\Models\CustomerEngineerCoverage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class SetEngineerCoverage
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param list<int|string> $userIds */
    public function __invoke(User $actor, Customer $customer, array $userIds): Customer
    {
        Gate::forUser($actor)->authorize('manageCoverage', $customer);

        $data = Validator::make(['user_ids' => $userIds], [
            'user_ids' => ['array'],
            'user_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where('is_active', true),
            ],
        ])->validate();

        return DB::transaction(function () use ($actor, $customer, $data): Customer {
            /** @var Customer $lockedCustomer */
            $lockedCustomer = Customer::query()->lockForUpdate()->findOrFail($customer->getKey());
            Gate::forUser($actor)->authorize('manageCoverage', $lockedCustomer);
            CustomerEngineerCoverage::query()
                ->where('customer_id', $lockedCustomer->getKey())
                ->lockForUpdate()
                ->get();

            $old = $lockedCustomer->coverageEngineers()->pluck('users.id')->all();
            CustomerEngineerCoverage::query()->where('customer_id', $lockedCustomer->getKey())->delete();

            foreach ($data['user_ids'] as $userId) {
                CustomerEngineerCoverage::query()->create([
                    'customer_id' => $lockedCustomer->getKey(),
                    'user_id' => $userId,
                    'assigned_by' => $actor->getKey(),
                ]);
            }

            ($this->recordAudit)($actor, 'customer.coverage_changed', $lockedCustomer, ['user_ids' => $old], [
                'user_ids' => $data['user_ids'],
            ]);

            return $lockedCustomer->refresh();
        });
    }
}
