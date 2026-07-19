<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final readonly class CreateCustomerGroup
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, array $input): CustomerGroup
    {
        Gate::forUser($actor)->authorize('create', CustomerGroup::class);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255', 'unique:customer_groups,name'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ])->validate();

        $data['sort_order'] ??= 0;
        $data['is_active'] ??= true;

        return DB::transaction(function () use ($actor, $data): CustomerGroup {
            $group = CustomerGroup::query()->create($data);
            ($this->recordAudit)($actor, 'customer.group_created', $group, [], $group->only(array_keys($data)));

            return $group;
        });
    }
}
