<?php

namespace App\Http\Controllers;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Models\CaseRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class PrintCaseController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(CaseRecord $caseRecord): View
    {
        $this->authorize('view', $caseRecord);
        $caseRecord->load([
            'customer',
            'contact',
            'handler',
            'activities' => fn ($query) => $query
                ->where('audience', ActivityAudience::Customer->value)
                ->where('is_system', false)
                ->with('author'),
        ]);

        return view('print.case', ['caseRecord' => $caseRecord]);
    }
}
