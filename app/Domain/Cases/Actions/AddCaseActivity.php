<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Events\CustomerReplyRecorded;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AddCaseActivity
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function __invoke(
        User $actor,
        CaseRecord $case,
        ActivityType $type,
        string $body,
        bool $important = false,
    ): CaseActivity {
        Gate::forUser($actor)->authorize('addActivity', $case);

        if ($type === ActivityType::System) {
            throw new DomainException('System activities can only be created by workflow actions.');
        }

        $body = trim($body);

        if ($body === '') {
            throw new DomainException('An activity message is required.');
        }

        return DB::transaction(function () use ($actor, $case, $type, $body, $important): CaseActivity {
            /** @var CaseRecord $lockedCase */
            $lockedCase = CaseRecord::query()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('addActivity', $lockedCase);

            if ($lockedCase->status === CaseStatus::Closed) {
                throw new DomainException('Reopen the case before adding a reply or note.');
            }

            $activity = CaseActivity::query()->create([
                'case_id' => $lockedCase->getKey(),
                'type' => $type,
                'audience' => $type === ActivityType::CustomerReply
                    ? ActivityAudience::Customer
                    : ActivityAudience::Internal,
                'body' => $body,
                'is_important' => $important,
                'is_system' => false,
                'created_by' => $actor->getKey(),
            ]);

            ($this->recordAudit)(
                $actor,
                'case.activity_added',
                $lockedCase,
                [],
                ['activity_id' => $activity->getKey(), 'audience' => $activity->audience->value],
            );

            if ($type === ActivityType::CustomerReply) {
                CustomerReplyRecorded::dispatch($lockedCase, $activity, $actor);
            }

            return $activity->load('author');
        });
    }
}
