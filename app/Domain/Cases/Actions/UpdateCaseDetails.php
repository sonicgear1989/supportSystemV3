<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\Cases\Events\CaseAssigned;
use App\Domain\Cases\Exceptions\StaleCaseVersion;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class UpdateCaseDetails
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, CaseRecord $case, int $expectedVersion, array $input): CaseRecord
    {
        Gate::forUser($actor)->authorize('update', $case);

        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:20000'],
            'document_number' => ['nullable', 'string', 'max:64'],
            'priority' => ['required', Rule::enum(Priority::class)],
            'reported_at' => ['required', 'date'],
            'handler_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'contact_id' => [
                'nullable',
                'integer',
                Rule::exists('contacts', 'id')->where(fn ($query) => $query
                    ->where('customer_id', $case->customer_id)
                    ->where(fn ($contacts) => $contacts
                        ->where('is_active', true)
                        ->orWhere('id', $case->contact_id))),
            ],
            'customer_visible' => ['required', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($actor, $case, $expectedVersion, $data): CaseRecord {
            /** @var CaseRecord $locked */
            $locked = CaseRecord::query()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('update', $locked);

            if ($locked->lock_version !== $expectedVersion) {
                throw new StaleCaseVersion;
            }

            if ($locked->status === CaseStatus::Closed) {
                throw new DomainException('Closed case details are locked. Reopen the case before editing it.');
            }

            $handler = User::query()->active()->findOrFail($data['handler_id']);
            if ($locked->handler_id !== $handler->getKey()) {
                Gate::forUser($actor)->authorize('reassign', $locked);
            }

            $contact = filled($data['contact_id'] ?? null)
                ? Contact::query()
                    ->where('customer_id', $locked->customer_id)
                    ->where(fn ($contacts) => $contacts
                        ->where('is_active', true)
                        ->orWhere('id', $locked->contact_id))
                    ->findOrFail($data['contact_id'])
                : null;
            $old = $locked->only([
                'title', 'description', 'document_number', 'priority', 'reported_at',
                'handler_id', 'contact_id', 'customer_visible',
            ]);
            $previousHandlerId = $locked->handler_id;

            $locked->forceFill([
                'title' => trim($data['title']),
                'description' => trim($data['description']),
                'document_number' => filled($data['document_number'] ?? null) ? trim($data['document_number']) : null,
                'priority' => Priority::from($data['priority']),
                'reported_at' => CarbonImmutable::parse($data['reported_at'])->utc(),
                'handler_id' => $handler->getKey(),
                'contact_id' => $contact?->getKey(),
                'contact_name' => $contact?->name,
                'email' => $contact?->email,
                'phone' => $contact ? ($contact->phone ?? $contact->mobile) : $locked->customer?->phone,
                'customer_visible' => $data['customer_visible'],
                'updated_by' => $actor->getKey(),
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            if ($previousHandlerId !== $handler->getKey()) {
                CaseActivity::query()->create([
                    'case_id' => $locked->getKey(),
                    'type' => ActivityType::System,
                    'audience' => ActivityAudience::Internal,
                    'body' => "Case reassigned to {$handler->name}.",
                    'is_system' => true,
                    'created_by' => $actor->getKey(),
                ]);
            }

            ($this->recordAudit)(
                $actor,
                'case.details_updated',
                $locked,
                $old,
                $locked->only(array_keys($old)),
            );

            $updated = $locked->fresh(['customer', 'contact', 'handler']) ?? $locked;
            if ($previousHandlerId !== $handler->getKey()) {
                CaseAssigned::dispatch($updated, $actor);
            }

            return $updated;
        });
    }
}
