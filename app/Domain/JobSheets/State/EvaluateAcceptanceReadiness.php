<?php

namespace App\Domain\JobSheets\State;

use App\Domain\Cases\Enums\CaseStatus;
use App\Models\CaseRecord;
use App\Models\JobSheet;
use App\Models\TimeLog;

final class EvaluateAcceptanceReadiness
{
    public function __invoke(JobSheet $job): AcceptanceReadiness
    {
        $blockers = [];
        $caseIds = $job->activeCaseLinks()->pluck('case_record_id');

        if ($caseIds->isEmpty()) {
            $blockers[] = 'Link at least one case.';
        } else {
            $allowed = [
                CaseStatus::OnHold->value,
                CaseStatus::PendingCustomer->value,
                CaseStatus::Pending->value,
                CaseStatus::Complete->value,
            ];
            $notReady = CaseRecord::query()
                ->whereKey($caseIds)
                ->whereNotIn('status', $allowed)
                ->pluck('case_number')
                ->all();

            if ($notReady !== []) {
                $blockers[] = 'Move these cases to a waiting or complete state: '.implode(', ', $notReady).'.';
            }
        }

        if (! TimeLog::query()->where('job_sheet_id', $job->getKey())->whereNotNull('ended_at')->exists()) {
            $blockers[] = 'Record and stop at least one work log.';
        }

        if (TimeLog::query()->where('job_sheet_id', $job->getKey())->whereNull('ended_at')->exists()) {
            $blockers[] = 'Stop every running timer explicitly; requesting acceptance never stops timers.';
        }

        return new AcceptanceReadiness($blockers);
    }
}
