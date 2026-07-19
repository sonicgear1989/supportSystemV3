<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final readonly class AddCustomerNote
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function __invoke(User $actor, Customer $customer, string $body): CustomerNote
    {
        Gate::forUser($actor)->authorize('addNote', $customer);
        $data = Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:10000']])->validate();

        return DB::transaction(function () use ($actor, $customer, $data): CustomerNote {
            $note = CustomerNote::query()->create([
                'customer_id' => $customer->getKey(),
                'body' => $data['body'],
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            ($this->recordAudit)($actor, 'customer.note_created', $note, [], ['body' => $note->body], [
                'customer_id' => $customer->public_id,
            ]);

            return $note;
        });
    }
}
