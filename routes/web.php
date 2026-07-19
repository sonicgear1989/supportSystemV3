<?php

use App\Domain\Platform\Audit\RecordAudit;
use App\Http\Controllers\DownloadReportExportController;
use App\Http\Controllers\PrintCaseController;
use App\Http\Controllers\PrintJobSheetController;
use App\Http\Controllers\ReadinessController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Livewire\Auth\Login;
use App\Livewire\Cases\CaseCreate;
use App\Livewire\Cases\CaseIndex;
use App\Livewire\Cases\CaseWorkspace;
use App\Livewire\Customers\Index as CustomerIndex;
use App\Livewire\Customers\Show as CustomerShow;
use App\Livewire\Dashboard\Index as DashboardIndex;
use App\Livewire\JobSheets\JobCreate;
use App\Livewire\JobSheets\JobIndex;
use App\Livewire\JobSheets\JobWorkspace;
use App\Livewire\Profile\Preferences as ProfilePreferences;
use App\Livewire\Profile\Show as ProfileShow;
use App\Livewire\Reports\Index as ReportIndex;
use App\Livewire\Settings\AuditLogIndex;
use App\Livewire\Settings\CustomerGroups;
use App\Livewire\Settings\Index as SettingsIndex;
use App\Livewire\Settings\LoginSecurity as LoginSecuritySettings;
use App\Livewire\Settings\Users as UserSettings;
use App\Livewire\Work\Index as WorkIndex;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/ready', ReadinessController::class)->middleware('throttle:60,1')->name('health.ready');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::get('/', DashboardIndex::class)->name('dashboard.index');
    Route::get('/work', WorkIndex::class)->name('work.index');

    Route::get('/cases', CaseIndex::class)->name('cases.index');
    Route::get('/cases/new', CaseCreate::class)->name('cases.create');
    Route::get('/cases/{caseRecord}/print', PrintCaseController::class)->name('cases.print');
    Route::get('/cases/{caseRecord}', CaseWorkspace::class)->name('cases.show');

    Route::get('/job-sheets', JobIndex::class)->name('jobs.index');
    Route::get('/job-sheets/new', JobCreate::class)->name('jobs.create');
    Route::get('/job-sheets/{jobSheet}/print', PrintJobSheetController::class)->name('jobs.print');
    Route::get('/job-sheets/{jobSheet}', JobWorkspace::class)->name('jobs.show');

    Route::get('/customers', CustomerIndex::class)->name('customers.index');
    Route::get('/customers/{customer}', CustomerShow::class)->name('customers.show');

    Route::get('/reports', ReportIndex::class)->name('reports.index');
    Route::get('/reports/{export}/download', DownloadReportExportController::class)->name('reports.download');

    Route::get('/settings', SettingsIndex::class)->name('settings.index');
    Route::get('/settings/users', UserSettings::class)->name('settings.users');
    Route::get('/settings/customer-groups', CustomerGroups::class)->name('settings.groups');
    Route::get('/settings/audit-log', AuditLogIndex::class)->name('settings.audit');
    Route::get('/settings/login-security', LoginSecuritySettings::class)->name('settings.login-security');

    Route::get('/profile', ProfileShow::class)->name('profile.edit');
    Route::get('/preferences', ProfilePreferences::class)->name('preferences.edit');

    Route::post('/notifications/read-all', function (Request $request) {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    })->name('notifications.read-all');

    Route::post('/notifications/{notification}/read', function (Request $request, string $notification) {
        $entry = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $entry->markAsRead();
        $target = (string) data_get($entry->data, 'url', route('work.index', absolute: false));
        if (! Str::startsWith($target, '/') || Str::startsWith($target, '//')) {
            $target = route('work.index', absolute: false);
        }

        return redirect()->to($target);
    })->name('notifications.read');

    Route::post('/logout', function (Request $request, RecordAudit $audit) {
        /** @var User $user */
        $user = $request->user();
        $audit($user, 'identity.signed_out', $user);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
