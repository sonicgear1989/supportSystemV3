<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final readonly class UpdateCustomerGroup
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, CustomerGroup $group, array $input): CustomerGroup
    {
        Gate::forUser($actor)->authorize('update', $group);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255', 'unique:customer_groups,name,'.$group->getKey()],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($actor, $group, $data): CustomerGroup {
            $old = $group->only(array_keys($data));
            $group->update($data);
            ($this->recordAudit)($actor, 'customer.group_updated', $group, $old, $group->only(array_keys($data)));

            return $group->refresh();
        });
    }
}
