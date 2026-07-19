<?php

namespace App\Livewire\JobSheets;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Actions\AcceptJob;
use App\Domain\JobSheets\Actions\ArchiveJob;
use App\Domain\JobSheets\Actions\CancelJob;
use App\Domain\JobSheets\Actions\ForceStopJobTimer;
use App\Domain\JobSheets\Actions\LinkCaseToJob;
use App\Domain\JobSheets\Actions\RequestJobAcceptance;
use App\Domain\JobSheets\Actions\StartJobTimer;
use App\Domain\JobSheets\Actions\StopJobTimer;
use App\Domain\JobSheets\Actions\UnlinkCaseFromJob;
use App\Domain\JobSheets\Actions\UpdateJobDetails;
use App\Domain\JobSheets\Actions\UpdateJobDiscount;
use App\Domain\JobSheets\Actions\WithdrawJobAcceptance;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Domain\JobSheets\State\AcceptanceReadiness;
use App\Domain\JobSheets\State\EvaluateAcceptanceReadiness;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class JobWorkspace extends Component
{
    public JobSheet $jobSheet;

    #[Locked]
    public int $expectedVersion;

    public string $selectedCaseId = '';

    public string $timerRemark = '';

    public int $discountMinutes = 0;

    public string $discountReason = '';

    public string $cancellationReason = '';

    public bool $confirmingAcceptance = false;

    public bool $confirmingCancellation = false;

    public bool $editingDetails = false;

    public bool $editingBilling = false;

    public bool $confirmingArchive = false;

    public ?int $forceStopLogId = null;

    public string $forceStopReason = '';

    public string $detailServiceAt = '';

    public string $detailServiceType = '';

    public string $detailEngineerId = '';

    public string $detailContactId = '';

    public string $detailRemarks = '';

    public function mount(JobSheet $jobSheet): void
    {
        Gate::authorize('view', $jobSheet);
        $this->jobSheet = $jobSheet;
        $this->expectedVersion = $jobSheet->lock_version;
        $this->discountMinutes = $jobSheet->discount_minutes;
        $this->discountReason = $jobSheet->discount_reason ?? '';
        $this->fillDetailFields();
    }

    #[Computed]
    public function acceptanceReadiness(): AcceptanceReadiness
    {
        return app(EvaluateAcceptanceReadiness::class)($this->jobSheet);
    }

    /** @return Collection<int, CaseRecord> */
    #[Computed]
    public function availableCases(): Collection
    {
        return CaseRecord::query()
            ->visibleTo($this->actor())
            ->where('customer_id', $this->jobSheet->customer_id)
            ->where('status', '!=', CaseStatus::Closed->value)
            ->whereNotIn('id', JobCaseLink::query()
                ->whereNotNull('active_case_record_id')
                ->select('active_case_record_id'))
            ->orderByDesc('reported_at')
            ->get(['id', 'case_number', 'title', 'status']);
    }

    #[Computed]
    public function myRunningTimer(): ?TimeLog
    {
        /** @var TimeLog|null */
        return $this->jobSheet->runningTimeLogs()->where('user_id', Auth::id())->first();
    }

    /** @return Collection<int, TimeLog> */
    #[Computed]
    public function runningTimers(): Collection
    {
        return $this->jobSheet->runningTimeLogs()
            ->with('user:id,name,is_active')
            ->oldest('started_at')
            ->get();
    }

    /** @return Collection<int, Contact> */
    #[Computed]
    public function jobContacts(): Collection
    {
        return Contact::query()
            ->where('customer_id', $this->jobSheet->customer_id)
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->orWhere('id', $this->jobSheet->contact_id))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function jobEngineers(): Collection
    {
        return User::query()->active()->orderBy('name')->get(['id', 'name', 'role']);
    }

    public function startTimer(StartJobTimer $start): void
    {
        $this->mutate('timer', function () use ($start): void {
            $start($this->actor(), $this->jobSheet, $this->expectedVersion);
        }, 'job-timer-started');
    }

    public function stopTimer(StopJobTimer $stop): void
    {
        $this->validate(['timerRemark' => ['nullable', 'string', 'max:2000']]);
        $this->mutate('timer', function () use ($stop): void {
            $stop(
                $this->actor(),
                $this->jobSheet,
                $this->expectedVersion,
                remark: $this->timerRemark ?: null,
            );
            $this->timerRemark = '';
        }, 'job-timer-stopped');
    }

    public function reviewForceStop(int $timeLogId): void
    {
        Gate::authorize('forceStopTimer', $this->jobSheet);
        $this->jobSheet->runningTimeLogs()->findOrFail($timeLogId);
        $this->forceStopLogId = $timeLogId;
        $this->forceStopReason = '';
        $this->resetValidation('forceStopReason');
    }

    public function forceStopTimer(ForceStopJobTimer $forceStop): void
    {
        $this->validate([
            'forceStopLogId' => ['required', 'integer'],
            'forceStopReason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $this->mutate('forceStopReason', function () use ($forceStop): void {
            $timer = $this->jobSheet->runningTimeLogs()->findOrFail($this->forceStopLogId);
            $forceStop(
                $this->actor(),
                $this->jobSheet,
                $timer,
                $this->expectedVersion,
                $this->forceStopReason,
            );
            $this->forceStopLogId = null;
            $this->forceStopReason = '';
        }, 'job-timer-force-stopped');
    }

    public function linkCase(LinkCaseToJob $link): void
    {
        $this->validate(['selectedCaseId' => ['required', 'integer', 'exists:case_records,id']]);
        $this->mutate('selectedCaseId', function () use ($link): void {
            $case = CaseRecord::query()->findOrFail($this->selectedCaseId);
            $link($this->actor(), $this->jobSheet, $case, $this->expectedVersion);
            $this->selectedCaseId = '';
        }, 'job-case-linked');
    }

    public function unlinkCase(int $caseId, UnlinkCaseFromJob $unlink): void
    {
        $this->mutate('linkedCases', function () use ($caseId, $unlink): void {
            $case = CaseRecord::query()->findOrFail($caseId);
            $unlink($this->actor(), $this->jobSheet, $case, $this->expectedVersion);
        }, 'job-case-unlinked');
    }

    public function updateDiscount(UpdateJobDiscount $update): void
    {
        $this->validate([
            'discountMinutes' => ['required', 'integer', 'min:0'],
            'discountReason' => ['required_unless:discountMinutes,0', 'nullable', 'string', 'max:2000'],
        ]);
        $this->mutate('discountMinutes', function () use ($update): void {
            $update(
                $this->actor(),
                $this->jobSheet,
                $this->expectedVersion,
                $this->discountMinutes,
                $this->discountReason ?: null,
            );
            $this->editingBilling = false;
        }, 'job-discount-updated');
    }

    public function beginEditingBilling(): void
    {
        Gate::authorize('update', $this->jobSheet);
        $this->discountMinutes = $this->jobSheet->discount_minutes;
        $this->discountReason = $this->jobSheet->discount_reason ?? '';
        $this->editingBilling = true;
        $this->resetValidation();
    }

    public function cancelEditingBilling(): void
    {
        $this->discountMinutes = $this->jobSheet->discount_minutes;
        $this->discountReason = $this->jobSheet->discount_reason ?? '';
        $this->editingBilling = false;
        $this->resetValidation();
    }

    public function beginEditingDetails(): void
    {
        Gate::authorize('update', $this->jobSheet);
        $this->fillDetailFields();
        $this->editingDetails = true;
    }

    public function cancelEditingDetails(): void
    {
        $this->resetValidation();
        $this->fillDetailFields();
        $this->editingDetails = false;
    }

    public function saveDetails(UpdateJobDetails $update): void
    {
        $validated = $this->validate([
            'detailServiceAt' => ['nullable', 'date'],
            'detailServiceType' => ['required', Rule::enum(ServiceType::class)],
            'detailEngineerId' => ['required', 'integer'],
            'detailContactId' => ['nullable', 'integer'],
            'detailRemarks' => ['nullable', 'string', 'max:10000'],
        ]);

        $this->mutate('details', function () use ($update, $validated): void {
            $serviceAt = filled($validated['detailServiceAt'])
                ? CarbonImmutable::createFromFormat(
                    'Y-m-d\TH:i',
                    $validated['detailServiceAt'],
                    config('app.display_timezone'),
                )->utc()
                : null;
            $update($this->actor(), $this->jobSheet, $this->expectedVersion, [
                'service_at' => $serviceAt,
                'service_type' => $validated['detailServiceType'],
                'engineer_id' => (int) $validated['detailEngineerId'],
                'contact_id' => filled($validated['detailContactId']) ? (int) $validated['detailContactId'] : null,
                'remarks' => $validated['detailRemarks'] ?: null,
            ]);
            $this->editingDetails = false;
        }, 'job-details-updated');
    }

    public function requestAcceptance(RequestJobAcceptance $request): void
    {
        $this->mutate('acceptance', function () use ($request): void {
            $request($this->actor(), $this->jobSheet, $this->expectedVersion);
            $this->confirmingAcceptance = false;
        }, 'job-acceptance-requested');
    }

    public function acceptJob(AcceptJob $accept): void
    {
        $this->mutate('acceptance', function () use ($accept): void {
            $accept($this->actor(), $this->jobSheet, $this->expectedVersion);
        }, 'job-accepted');
    }

    public function withdrawAcceptance(WithdrawJobAcceptance $withdraw): void
    {
        $this->mutate('acceptance', function () use ($withdraw): void {
            $withdraw($this->actor(), $this->jobSheet, $this->expectedVersion);
        }, 'job-acceptance-withdrawn');
    }

    public function cancelJob(CancelJob $cancel): void
    {
        $this->validate(['cancellationReason' => ['required', 'string', 'max:2000']]);
        $this->mutate('cancellationReason', function () use ($cancel): void {
            $cancel(
                $this->actor(),
                $this->jobSheet,
                $this->expectedVersion,
                $this->cancellationReason,
            );
            $this->confirmingCancellation = false;
        }, 'job-cancelled');
    }

    public function archiveJob(ArchiveJob $archive): mixed
    {
        try {
            $archive($this->actor(), $this->jobSheet);
            session()->flash('status', "{$this->jobSheet->job_number} archived.");

            return $this->redirectRoute('jobs.index', ['scope' => 'archived'], navigate: true);
        } catch (DomainException $exception) {
            $this->confirmingArchive = false;
            $this->addError('archive', $exception->getMessage());

            return null;
        }
    }

    public function render(): View
    {
        Gate::authorize('view', $this->jobSheet);
        $this->jobSheet->load([
            'engineer',
            'activeCaseLinks.caseRecord',
            'timeLogs.user',
            'transitions.actor',
        ]);

        return view('livewire.job-sheets.job-workspace')
            ->layout('layouts.app', ['title' => $this->jobSheet->job_number]);
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }

    private function mutate(string $errorBag, callable $callback, string $event): void
    {
        try {
            $callback();
            $this->jobSheet = $this->jobSheet->fresh() ?? $this->jobSheet;
            $this->expectedVersion = $this->jobSheet->lock_version;
            unset($this->acceptanceReadiness, $this->availableCases, $this->myRunningTimer, $this->runningTimers);
            $this->dispatch($event);
        } catch (DomainException $exception) {
            $this->addError($errorBag, $exception->getMessage());
            $this->jobSheet->refresh();
            $this->expectedVersion = $this->jobSheet->lock_version;
            unset($this->acceptanceReadiness, $this->availableCases, $this->myRunningTimer, $this->runningTimers);
        }
    }

    private function fillDetailFields(): void
    {
        $this->detailServiceAt = $this->jobSheet->service_at
            ?->timezone(config('app.display_timezone'))
            ->format('Y-m-d\TH:i') ?? '';
        $this->detailServiceType = $this->jobSheet->service_type->value;
        $this->detailEngineerId = (string) $this->jobSheet->engineer_id;
        $this->detailContactId = (string) ($this->jobSheet->contact_id ?? '');
        $this->detailRemarks = $this->jobSheet->remarks ?? '';
    }
}
