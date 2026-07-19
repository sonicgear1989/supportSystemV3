<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Enums\ServiceType;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\Contact;
use App\Models\JobSheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class UpdateJobDetails
{
    public function __construct(
        private JobStateMachine $stateMachine,
        private JobMutation $mutation,
    ) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, JobSheet $job, int $expectedVersion, array $input): JobSheet
    {
        Gate::forUser($actor)->authorize('update', $job);

        $data = Validator::make($input, [
            'service_at' => ['nullable', 'date'],
            'service_type' => ['required', Rule::enum(ServiceType::class)],
            'engineer_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'contact_id' => [
                'nullable',
                'integer',
                Rule::exists('contacts', 'id')->where(fn ($query) => $query
                    ->where('customer_id', $job->customer_id)
                    ->where(fn ($contacts) => $contacts
                        ->where('is_active', true)
                        ->orWhere('id', $job->contact_id))),
            ],
            'remarks' => ['nullable', 'string', 'max:10000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $job, $expectedVersion, $data): JobSheet {
            $locked = $this->mutation->lock($job, $expectedVersion);
            Gate::forUser($actor)->authorize('update', $locked);
            $this->stateMachine->assertEditable($locked->status);

            $engineer = User::query()->active()->findOrFail($data['engineer_id']);
            if ($locked->engineer_id !== $engineer->getKey()) {
                Gate::forUser($actor)->authorize('manageAssignments', JobSheet::class);
            }

            $contact = filled($data['contact_id'] ?? null)
                ? Contact::query()
                    ->where('customer_id', $locked->customer_id)
                    ->where(fn ($contacts) => $contacts
                        ->where('is_active', true)
                        ->orWhere('id', $locked->contact_id))
                    ->findOrFail($data['contact_id'])
                : null;
            $old = $locked->only(['service_at', 'service_type', 'engineer_id', 'contact_id', 'remarks']);

            $this->mutation->update($locked, $actor, [
                'service_at' => filled($data['service_at'] ?? null)
                    ? CarbonImmutable::parse($data['service_at'])->utc()
                    : null,
                'service_type' => ServiceType::from($data['service_type']),
                'engineer_id' => $engineer->getKey(),
                'contact_id' => $contact?->getKey(),
                'contact_name' => $contact?->name,
                'email' => $contact?->email,
                'phone' => $contact ? ($contact->phone ?? $contact->mobile) : $locked->customer?->phone,
                'remarks' => filled($data['remarks'] ?? null) ? trim($data['remarks']) : null,
            ]);
            $this->mutation->audit(
                $actor,
                'job.details_updated',
                $locked,
                $old,
                $locked->only(array_keys($old)),
            );

            return $locked->fresh(['customer', 'contact', 'engineer']) ?? $locked;
        });
    }
}
