<?php

namespace App\Http\Controllers;

use App\Models\JobSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class PrintJobSheetController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(JobSheet $jobSheet): View
    {
        $this->authorize('view', $jobSheet);
        $jobSheet->load([
            'customer',
            'contact',
            'engineer',
            'acceptor',
            'activeCaseLinks' => fn ($query) => $query
                ->whereHas('caseRecord', fn ($caseQuery) => $caseQuery->where('customer_visible', true))
                ->with('caseRecord'),
            'timeLogs.user',
        ]);

        return view('print.job-sheet', ['jobSheet' => $jobSheet]);
    }
}
