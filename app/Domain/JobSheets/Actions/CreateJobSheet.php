<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Data\CreateJobSheetData;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobMutation;
use App\Models\JobSheet;
use App\Models\JobTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class CreateJobSheet
{
    public function __construct(private readonly JobMutation $mutation) {}

    public function __invoke(User $actor, CreateJobSheetData $data): JobSheet
    {
        Gate::forUser($actor)->authorize('create', JobSheet::class);
        Gate::forUser($actor)->authorize('view', $data->customer);

        if ($data->engineer !== null && ! $data->engineer->is($actor)) {
            Gate::forUser($actor)->authorize('manageAssignments', JobSheet::class);
        }

        if ($data->contact !== null && $data->contact->customer_id !== $data->customer->getKey()) {
            throw new JobInvariantViolation('The selected contact does not belong to this customer.');
        }

        if (! $data->customer->is_active) {
            throw new JobInvariantViolation('A job cannot be created for an archived customer.');
        }

        return DB::transaction(function () use ($actor, $data): JobSheet {
            $temporaryNumber = 'TMP-'.Str::ulid();
            $job = JobSheet::query()->create([
                'job_number' => $temporaryNumber,
                'customer_id' => $data->customer->getKey(),
                'contact_id' => $data->contact?->getKey(),
                'engineer_id' => $data->engineer?->getKey() ?? $actor->getKey(),
                'customer_name' => $data->customer->name,
                'contact_name' => $data->contact?->name,
                'address' => $data->customer->address,
                'email' => $data->contact?->email,
                'phone' => $data->contact ? ($data->contact->phone ?? $data->customer->phone) : $data->customer->phone,
                'service_at' => $data->serviceAt?->copy()->utc(),
                'service_type' => $data->serviceType,
                'status' => JobStatus::Active,
                'remarks' => filled($data->remarks) ? trim((string) $data->remarks) : null,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            $job->forceFill(['job_number' => sprintf('JS-%s-%06d', now()->format('Y'), $job->getKey())])->save();

            JobTransition::query()->create([
                'job_sheet_id' => $job->getKey(),
                'from_status' => null,
                'to_status' => JobStatus::Active,
                'event' => 'job.created',
                'actor_id' => $actor->getKey(),
                'occurred_at' => now(),
            ]);

            $this->mutation->audit(
                $actor,
                'job.created',
                $job,
                [],
                [
                    'job_number' => $job->job_number,
                    'customer_id' => $job->customer_id,
                    'service_type' => $job->service_type->value,
                    'status' => $job->status->value,
                ],
            );

            return $job->fresh() ?? $job;
        });
    }
}
