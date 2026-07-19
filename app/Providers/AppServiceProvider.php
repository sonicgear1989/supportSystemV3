<?php

namespace App\Providers;

use App\Domain\Cases\Events\CaseAssigned;
use App\Domain\Cases\Events\CustomerReplyRecorded;
use App\Domain\JobSheets\Events\JobAcceptanceRequested;
use App\Domain\JobSheets\Events\JobAccepted;
use App\Domain\JobSheets\Events\JobCancelled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Listeners\EmailCustomerCaseReply;
use App\Listeners\NotifyAcceptanceReviewers;
use App\Listeners\NotifyCaseAssignee;
use App\Listeners\NotifyJobEngineer;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware(EnsureUserIsActive::class);

        Event::listen(CaseAssigned::class, NotifyCaseAssignee::class);
        Event::listen(CustomerReplyRecorded::class, EmailCustomerCaseReply::class);
        Event::listen(JobAcceptanceRequested::class, NotifyAcceptanceReviewers::class);
        Event::listen(JobAccepted::class, NotifyJobEngineer::class);
        Event::listen(JobCancelled::class, NotifyJobEngineer::class);
    }
}
