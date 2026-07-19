<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Data\CreateCaseData;
use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Events\CaseAssigned;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\CaseTransition;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateCase
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function __invoke(User $actor, CreateCaseData $data): CaseRecord
    {
        Gate::forUser($actor)->authorize('create', CaseRecord::class);

        return DB::transaction(function () use ($actor, $data): CaseRecord {
            $customer = Customer::query()->findOrFail($data->customerId);
            Gate::forUser($actor)->authorize('view', $customer);
            $contact = $data->contactId === null
                ? null
                : Contact::query()->whereBelongsTo($customer)->findOrFail($data->contactId);
            $handler = User::query()->where('is_active', true)->findOrFail($data->handlerId);
            if (! $handler->is($actor)) {
                Gate::forUser($actor)->authorize('manageAssignments', CaseRecord::class);
            }
            $status = $handler->is($actor) ? CaseStatus::Acknowledged : CaseStatus::Open;

            $case = CaseRecord::query()->create([
                'case_number' => 'PENDING-'.(string) str()->ulid(),
                'document_number' => $data->documentNumber,
                'title' => $data->title,
                'reported_at' => $data->reportedAt ?? now(),
                'customer_id' => $customer->getKey(),
                'contact_id' => $contact?->getKey(),
                'customer_name' => $customer->name,
                'contact_name' => $contact?->name,
                'address' => $customer->address,
                'email' => $contact?->email,
                'phone' => $contact ? ($contact->phone ?? $contact->mobile) : $customer->phone,
                'customer_visible' => true,
                'priority' => $data->priority,
                'status' => $status,
                'description' => $data->description,
                'handler_id' => $handler->getKey(),
                'acknowledged_at' => $status === CaseStatus::Acknowledged ? now() : null,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            $case->forceFill([
                'case_number' => sprintf('CASE-%s-%06d', now()->format('Ym'), $case->getKey()),
            ])->saveQuietly();

            CaseTransition::query()->create([
                'case_id' => $case->getKey(),
                'from_status' => null,
                'to_status' => $status,
                'actor_id' => $actor->getKey(),
                'context' => ['handler_id' => $handler->getKey()],
            ]);

            CaseActivity::query()->create([
                'case_id' => $case->getKey(),
                'type' => ActivityType::System,
                'audience' => ActivityAudience::Internal,
                'body' => "Case created and assigned to {$handler->name}.",
                'is_system' => true,
                'created_by' => $actor->getKey(),
            ]);

            ($this->recordAudit)(
                $actor,
                'case.created',
                $case,
                [],
                ['status' => $status->value, 'handler_id' => $handler->getKey()],
            );

            $case = $case->fresh(['customer', 'contact', 'handler']) ?? $case;
            CaseAssigned::dispatch($case, $actor);

            return $case;
        });
    }
}
