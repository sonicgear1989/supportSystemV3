<?php

namespace App\Livewire\Dashboard;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use App\Support\UiText;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;

final class Index extends Component
{
    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $timezone = config('app.display_timezone', 'Asia/Kuala_Lumpur');
        $now = CarbonImmutable::now($timezone);
        $monthStart = $now->startOfMonth()->utc();
        $monthEnd = $now->endOfMonth()->utc();

        $metrics = [
            'open_cases' => $this->casesFor($user)->open()->count(),
            'high_priority' => $this->casesFor($user)
                ->open()
                ->whereIn('priority', [Priority::High->value, Priority::Urgent->value])
                ->count(),
            'active_timers' => TimeLog::query()
                ->whereNull('ended_at')
                ->whereIn('job_sheet_id', $this->jobsFor($user)->select('id'))
                ->count(),
            'pending_acceptance' => $this->jobsFor($user)
                ->where('status', JobStatus::PendingAcceptance->value)
                ->count(),
            'billable_minutes' => (int) $this->jobsFor($user)
                ->where('status', JobStatus::Accepted->value)
                ->whereBetween('service_at', [$monthStart, $monthEnd])
                ->sum('billable_minutes'),
        ];

        $periodStart = $now->subDays(6)->startOfDay()->utc();
        $openedCases = $this->casesFor($user)
            ->where('reported_at', '>=', $periodStart)
            ->get(['reported_at']);
        $closedCases = $this->casesFor($user)
            ->whereNotNull('closed_at')
            ->where('closed_at', '>=', $periodStart)
            ->get(['closed_at']);

        $trend = collect(range(6, 0))->map(function (int $daysAgo) use ($closedCases, $now, $openedCases, $timezone): array {
            $day = $now->subDays($daysAgo);

            return [
                'label' => $day->format('D'),
                'date' => $day->format('j M'),
                'opened' => $openedCases->filter(fn (CaseRecord $case): bool => $case->reported_at->timezone($timezone)->isSameDay($day))->count(),
                'closed' => $closedCases->filter(fn (CaseRecord $case): bool => $case->closed_at?->timezone($timezone)->isSameDay($day) ?? false)->count(),
            ];
        });
        $trendMax = max(1, (int) $trend->max('opened'), (int) $trend->max('closed'));
        $openedPoints = $this->chartPoints($trend, 'opened', $trendMax);
        $closedPoints = $this->chartPoints($trend, 'closed', $trendMax);
        $openedArea = "24,142 {$openedPoints} 660,142";

        $rawStatusCounts = $this->casesFor($user)
            ->get(['status'])
            ->countBy(fn (CaseRecord $case): string => $case->status->value);
        $statusTotal = max(1, $rawStatusCounts->sum());
        $caseStatuses = collect(CaseStatus::cases())
            ->map(fn (CaseStatus $status): array => [
                'label' => $status->label(),
                'count' => (int) $rawStatusCounts->get($status->value, 0),
                'percentage' => round(((int) $rawStatusCounts->get($status->value, 0) / $statusTotal) * 100, 1),
                'tone' => $this->statusTone($status),
            ])
            ->filter(fn (array $status): bool => $status['count'] > 0)
            ->values();

        $atRiskCases = $this->casesFor($user)
            ->open()
            ->whereIn('priority', [Priority::High->value, Priority::Urgent->value])
            ->with('handler:id,name')
            ->orderByRaw("case priority when 'U' then 1 when 'H' then 2 else 3 end")
            ->oldest('reported_at')
            ->limit(4)
            ->get();

        $teamUsers = $user->canManage()
            ? User::query()->active()->orderBy('name')->get()
            : collect([$user]);
        $teamLoad = $teamUsers->map(function (User $member): array {
            $openCases = CaseRecord::query()->open()->where('handler_id', $member->getKey())->count();
            $openJobs = JobSheet::query()->open()->where('engineer_id', $member->getKey())->count();

            return [
                'name' => UiText::title((string) $member->name),
                'initials' => Str::of($member->name)->squish()->explode(' ')->take(2)->map(fn (string $part): string => Str::substr($part, 0, 1))->join(''),
                'avatar_url' => $member->avatarUrl(),
                'open_cases' => $openCases,
                'open_jobs' => $openJobs,
                'total' => $openCases + $openJobs,
                'running' => TimeLog::query()->where('user_id', $member->getKey())->whereNull('ended_at')->exists(),
            ];
        });
        $teamMax = max(1, (int) $teamLoad->max('total'));
        $teamLoad = $teamLoad->map(fn (array $member): array => [
            ...$member,
            'percentage' => round(($member['total'] / $teamMax) * 100, 1),
        ]);

        $recentActivity = CaseActivity::query()
            ->whereIn('case_id', $this->casesFor($user)->select('id'))
            ->with(['supportCase:id,public_id,case_number,title', 'author:id,name'])
            ->latest()
            ->limit(5)
            ->get();

        return view('livewire.dashboard.index', compact(
            'atRiskCases',
            'caseStatuses',
            'closedPoints',
            'metrics',
            'openedArea',
            'openedPoints',
            'recentActivity',
            'teamLoad',
            'trend',
            'trendMax',
        ))->layout('layouts.app', ['title' => 'Dashboard']);
    }

    /** @return Builder<CaseRecord> */
    private function casesFor(User $user): Builder
    {
        return CaseRecord::query()->visibleTo($user);
    }

    /** @return Builder<JobSheet> */
    private function jobsFor(User $user): Builder
    {
        return JobSheet::query()->visibleTo($user);
    }

    /**
     * @param  Collection<int, array{label: string, date: string, opened: int, closed: int}>  $trend
     */
    private function chartPoints(Collection $trend, string $key, int $max): string
    {
        return $trend->values()->map(function (array $day, int $index) use ($key, $max): string {
            $x = 24 + ($index * 106);
            $y = 142 - (($day[$key] / $max) * 104);

            return $x.','.round($y, 1);
        })->join(' ');
    }

    private function statusTone(CaseStatus $status): string
    {
        return match ($status) {
            CaseStatus::Open, CaseStatus::Acknowledged => 'blue',
            CaseStatus::InProgress => 'indigo',
            CaseStatus::OnHold, CaseStatus::PendingCustomer, CaseStatus::Pending => 'amber',
            CaseStatus::Complete => 'green',
            CaseStatus::Closed => 'gray',
        };
    }
}
