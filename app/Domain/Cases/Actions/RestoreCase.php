<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class RestoreCase
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function __invoke(User $actor, CaseRecord $case): CaseRecord
    {
        Gate::forUser($actor)->authorize('restore', $case);

        return DB::transaction(function () use ($actor, $case): CaseRecord {
            /** @var CaseRecord $lockedCase */
            $lockedCase = CaseRecord::withTrashed()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('restore', $lockedCase);
            $lockedCase->restore();
            ($this->recordAudit)($actor, 'case.restored', $lockedCase, ['deleted_at' => $case->deleted_at], []);

            return $lockedCase->refresh();
        });
    }
}
