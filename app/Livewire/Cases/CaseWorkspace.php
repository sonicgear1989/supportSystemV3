<?php

namespace App\Livewire\Cases;

use App\Domain\Cases\Actions\AddCaseActivity;
use App\Domain\Cases\Actions\ArchiveCase;
use App\Domain\Cases\Actions\MarkFollowedCaseSeen;
use App\Domain\Cases\Actions\ToggleCaseFollower;
use App\Domain\Cases\Actions\TransitionCaseStatus;
use App\Domain\Cases\Actions\UpdateCaseDetails;
use App\Domain\Cases\CaseStateMachine;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\Cases\Exceptions\InvalidCaseTransition;
use App\Domain\Cases\Exceptions\StaleCaseVersion;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\Contact;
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

class CaseWorkspace extends Component
{
    public CaseRecord $caseRecord;

    #[Locked]
    public int $expectedVersion;

    public string $composerType = 'customer_reply';

    public string $message = '';

    public bool $important = false;

    public string $targetStatus = '';

    public string $transitionReason = '';

    public bool $confirmingTransition = false;

    public bool $editingDetails = false;

    public string $editTitle = '';

    public string $editDescription = '';

    public string $editDocumentNumber = '';

    public string $editPriority = '';

    public string $editReportedAt = '';

    public string $editHandlerId = '';

    public string $editContactId = '';

    public bool $editCustomerVisible = true;

    public bool $confirmingArchive = false;

    #[Locked]
    public int $activityLimit = 50;

    public function mount(CaseRecord $caseRecord, MarkFollowedCaseSeen $markSeen): void
    {
        Gate::authorize('view', $caseRecord);
        $this->caseRecord = $caseRecord;
        $this->expectedVersion = $caseRecord->lock_version;
        $this->fillDetailFields();
        $markSeen($this->actor(), $caseRecord);
    }

    /** @return Collection<int, CaseActivity> */
    #[Computed]
    public function activities(): Collection
    {
        return $this->caseRecord->activities()
            ->reorder()
            ->latest('created_at')
            ->latest('id')
            ->with('author')
            ->limit($this->activityLimit)
            ->get()
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->values();
    }

    #[Computed]
    public function activityTotal(): int
    {
        return $this->caseRecord->activities()->count();
    }

    public function loadEarlierActivity(): void
    {
        $this->activityLimit += 50;
        unset($this->activities);
    }

    public function archiveCase(ArchiveCase $archive): mixed
    {
        try {
            $archive($this->actor(), $this->caseRecord);
            session()->flash('status', "{$this->caseRecord->case_number} archived.");

            return $this->redirectRoute('cases.index', ['scope' => 'archived'], navigate: true);
        } catch (DomainException $exception) {
            $this->confirmingArchive = false;
            $this->addError('archive', $exception->getMessage());

            return null;
        }
    }

    /** @return list<CaseStatus> */
    #[Computed]
    public function allowedStatuses(): array
    {
        return app(CaseStateMachine::class)->allowedTargets($this->caseRecord->status);
    }

    #[Computed]
    public function isFollowing(): bool
    {
        /** @var User $user */
        $user = Auth::user();

        return $this->caseRecord->isFollowedBy($user);
    }

    public function postActivity(AddCaseActivity $addActivity): void
    {
        $validated = $this->validate([
            'composerType' => ['required', Rule::enum(ActivityType::class)],
            'message' => ['required', 'string', 'max:20000'],
            'important' => ['boolean'],
        ]);

        try {
            /** @var User $actor */
            $actor = Auth::user();
            $addActivity(
                $actor,
                $this->caseRecord,
                ActivityType::from($validated['composerType']),
                $validated['message'],
                $validated['important'],
            );

            $this->reset('message', 'important');
            unset($this->activities, $this->activityTotal);
            $this->dispatch('case-activity-added');
        } catch (DomainException $exception) {
            $this->addError('message', $exception->getMessage());
        }
    }

    public function reviewTransition(): void
    {
        $this->validate([
            'targetStatus' => ['required', Rule::enum(CaseStatus::class)],
            'transitionReason' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->confirmingTransition = true;
    }

    public function cancelTransition(): void
    {
        $this->confirmingTransition = false;
    }

    public function applyTransition(TransitionCaseStatus $transitionCase): void
    {
        if (! $this->confirmingTransition) {
            return;
        }

        try {
            /** @var User $actor */
            $actor = Auth::user();
            $this->caseRecord = $transitionCase(
                $actor,
                $this->caseRecord,
                CaseStatus::from($this->targetStatus),
                $this->expectedVersion,
                $this->transitionReason ?: null,
            );

            $this->reset('targetStatus', 'transitionReason', 'confirmingTransition');
            $this->expectedVersion = $this->caseRecord->lock_version;
            unset($this->activities, $this->activityTotal, $this->allowedStatuses);
            $this->dispatch('case-status-changed');
        } catch (InvalidCaseTransition|StaleCaseVersion $exception) {
            $this->confirmingTransition = false;
            $this->addError('targetStatus', $exception->getMessage());
            $this->caseRecord->refresh();
            $this->expectedVersion = $this->caseRecord->lock_version;
        }
    }

    public function toggleFollowing(ToggleCaseFollower $toggle): void
    {
        /** @var User $actor */
        $actor = Auth::user();
        $toggle($actor, $this->caseRecord);
        unset($this->isFollowing);
    }

    /** @return Collection<int, Contact> */
    #[Computed]
    public function availableContacts(): Collection
    {
        return Contact::query()
            ->where('customer_id', $this->caseRecord->customer_id)
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->orWhere('id', $this->caseRecord->contact_id))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function availableHandlers(): Collection
    {
        return User::query()->active()->orderBy('name')->get(['id', 'name', 'role']);
    }

    public function beginEditingDetails(): void
    {
        Gate::authorize('update', $this->caseRecord);
        $this->fillDetailFields();
        $this->editingDetails = true;
    }

    public function cancelEditingDetails(): void
    {
        $this->resetValidation();
        $this->fillDetailFields();
        $this->editingDetails = false;
    }

    public function saveDetails(UpdateCaseDetails $update): void
    {
        $validated = $this->validate([
            'editTitle' => ['required', 'string', 'max:180'],
            'editDescription' => ['required', 'string', 'max:20000'],
            'editDocumentNumber' => ['nullable', 'string', 'max:64'],
            'editPriority' => ['required', Rule::enum(Priority::class)],
            'editReportedAt' => ['required', 'date'],
            'editHandlerId' => ['required', 'integer'],
            'editContactId' => ['nullable', 'integer'],
            'editCustomerVisible' => ['boolean'],
        ]);

        try {
            /** @var User $actor */
            $actor = Auth::user();
            $reportedAt = CarbonImmutable::createFromFormat(
                'Y-m-d\TH:i',
                $validated['editReportedAt'],
                config('app.display_timezone'),
            )->utc();
            $this->caseRecord = $update($actor, $this->caseRecord, $this->expectedVersion, [
                'title' => $validated['editTitle'],
                'description' => $validated['editDescription'],
                'document_number' => $validated['editDocumentNumber'] ?: null,
                'priority' => $validated['editPriority'],
                'reported_at' => $reportedAt,
                'handler_id' => (int) $validated['editHandlerId'],
                'contact_id' => filled($validated['editContactId']) ? (int) $validated['editContactId'] : null,
                'customer_visible' => $validated['editCustomerVisible'],
            ]);
            $this->expectedVersion = $this->caseRecord->lock_version;
            $this->editingDetails = false;
            unset($this->activities, $this->activityTotal);
            $this->dispatch('case-details-updated');
        } catch (DomainException $exception) {
            $this->addError('editTitle', $exception->getMessage());
            $this->caseRecord->refresh();
            $this->expectedVersion = $this->caseRecord->lock_version;
            $this->fillDetailFields();
        }
    }

    public function render(): View
    {
        Gate::authorize('view', $this->caseRecord);
        $this->caseRecord->loadMissing(['customer', 'contact', 'handler', 'followers']);

        return view('livewire.cases.case-workspace')
            ->layout('layouts.app', ['title' => $this->caseRecord->case_number]);
    }

    private function fillDetailFields(): void
    {
        $this->editTitle = $this->caseRecord->title;
        $this->editDescription = $this->caseRecord->description;
        $this->editDocumentNumber = $this->caseRecord->document_number ?? '';
        $this->editPriority = $this->caseRecord->priority->value;
        $this->editReportedAt = $this->caseRecord->reported_at
            ->timezone(config('app.display_timezone'))
            ->format('Y-m-d\TH:i');
        $this->editHandlerId = (string) $this->caseRecord->handler_id;
        $this->editContactId = (string) ($this->caseRecord->contact_id ?? '');
        $this->editCustomerVisible = (bool) $this->caseRecord->customer_visible;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
