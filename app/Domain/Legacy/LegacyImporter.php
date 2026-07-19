<?php

namespace App\Domain\Legacy;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\Identity\Enums\Role;
use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\CaseActivity;
use App\Models\CaseFollower;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerEngineerCoverage;
use App\Models\CustomerGroup;
use App\Models\CustomerNote;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class LegacyImporter
{
    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(
        private readonly BillingCalculator $billing,
    ) {}

    /** @return array{counts: array<string, int>, warnings: list<string>} */
    public function import(bool $dryRun = false): array
    {
        $this->counts = [];
        $this->warnings = [];
        $source = DB::connection('legacy');
        $this->assertSource($source);

        $this->validateSource($source);

        if ($dryRun) {
            foreach ($this->sourceTables() as $name => $table) {
                $this->counts[$name] = $source->table($table)->where($this->sourceKey($table), '>', 0)->count();
            }

            return ['counts' => $this->counts, 'warnings' => $this->warnings];
        }

        $this->importUsers($source);
        $this->importCustomerGroups($source);
        $this->importCustomers($source);
        $this->importContacts($source);
        $this->importCustomerNotes($source);
        $this->importCoverage($source);
        $this->importCases($source);
        $this->importCaseActivities($source);
        $this->importCaseFollowers($source);
        $this->importJobs($source);
        $this->importJobLinks($source);
        $this->importTimeLogs($source);
        $this->recalculateJobs();

        return ['counts' => $this->counts, 'warnings' => $this->warnings];
    }

    private function assertSource(ConnectionInterface $source): void
    {
        foreach ($this->sourceTables() as $table) {
            if (! Schema::connection('legacy')->hasTable($table)) {
                throw new \RuntimeException("Legacy source table [{$table}] is missing.");
            }
        }
    }

    /** @return array<string, string> */
    private function sourceTables(): array
    {
        return [
            'users' => 'portal_user',
            'customer_groups' => 'portal_customergroup',
            'customers' => 'portal_customer',
            'contacts' => 'portal_pic',
            'customer_notes' => 'portal_customernote',
            'coverage' => 'portal_customer_engineer',
            'cases' => 'portal_case',
            'case_activities' => 'portal_casefeedback',
            'case_followers' => 'portal_casefollower',
            'jobs' => 'portal_service',
            'job_links' => 'portal_servicecase',
            'time_logs' => 'portal_serviceline',
        ];
    }

    private function sourceKey(string $table): string
    {
        return match ($table) {
            'portal_user' => 'user_id',
            'portal_customergroup' => 'customergroup_id',
            'portal_customer' => 'customer_id',
            'portal_pic' => 'pic_id',
            'portal_customernote' => 'customernote_id',
            'portal_customer_engineer' => 'customer_engineer_id',
            'portal_case' => 'case_id',
            'portal_casefeedback' => 'casefeedback_id',
            'portal_casefollower' => 'casefollower_id',
            'portal_service' => 'service_id',
            'portal_servicecase' => 'servicecase',
            'portal_serviceline' => 'serviceline_id',
            default => throw new \LogicException("Unknown legacy source table [{$table}]."),
        };
    }

    private function importUsers(ConnectionInterface $source): void
    {
        foreach ($source->table('portal_user')->where('user_id', '>', 0)->orderBy('user_id')->cursor() as $row) {
            $user = User::withTrashed()->where('legacy_id', $row->user_id)->orWhere('username', trim($row->user_acc))->first() ?? new User;
            $wasPreviouslyImported = $user->exists && $user->legacy_id !== null;
            $email = filter_var(trim((string) $row->user_email), FILTER_VALIDATE_EMAIL) ?: null;
            if ($email && User::withTrashed()->where('email', $email)->whereKeyNot($user->getKey())->exists()) {
                $this->warn("Duplicate user email [{$email}] on legacy user {$row->user_id}; imported without email.");
                $email = null;
            }
            $user->fill([
                'legacy_id' => $row->user_id,
                'username' => trim($row->user_acc),
                'name' => trim($row->user_fullname) ?: trim($row->user_acc),
                'email' => $email,
                'role' => $this->role((int) $row->user_position, "user {$row->user_id}")->value,
                'is_active' => (bool) $row->user_active,
                'last_login_at' => $this->date($row->lastlogin),
            ]);
            if (! $user->exists) {
                $user->password = Str::password(48);
                $user->legacy_password_hash = strtolower(trim($row->user_password));
            } elseif ($wasPreviouslyImported && $user->legacy_password_hash !== null && $user->legacy_password_upgraded_at === null) {
                $user->legacy_password_hash = strtolower(trim($row->user_password));
            }
            $user->save();
            $this->increment('users');
        }
    }

    private function importCustomerGroups(ConnectionInterface $source): void
    {
        foreach ($source->table('portal_customergroup')->where('customergroup_id', '>', 0)->orderBy('customergroup_id')->cursor() as $row) {
            CustomerGroup::query()->updateOrCreate(['legacy_id' => $row->customergroup_id], [
                'name' => trim($row->customergroup_name),
                'sort_order' => max(0, (int) $row->seqno),
                'is_active' => (bool) $row->isactive,
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('customer_groups');
        }
    }

    private function importCustomers(ConnectionInterface $source): void
    {
        $groups = CustomerGroup::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_customer')->where('customer_id', '>', 0)->orderBy('customer_id')->cursor() as $row) {
            Customer::query()->updateOrCreate(['legacy_id' => $row->customer_id], [
                'group_id' => $groups->get($row->customer_group),
                'name' => trim($row->customer_name),
                'address' => $this->nullableText($row->customer_address),
                'phone' => $this->nullableText($row->customer_tel),
                'preferred_handler_id' => $users->get($row->handleby),
                'suspension_message' => $this->nullableText($row->suspend_msg),
                'is_active' => (bool) $row->isactive,
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('customers');
        }
    }

    private function importContacts(ConnectionInterface $source): void
    {
        $customers = Customer::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_pic')->where('pic_id', '>', 0)->orderBy('pic_id')->cursor() as $row) {
            $customerId = $customers->get($row->customer_id);
            if (! $customerId) {
                $this->warn("Contact {$row->pic_id} skipped: customer {$row->customer_id} is missing.");

                continue;
            }
            Contact::query()->updateOrCreate(['legacy_id' => $row->pic_id], [
                'customer_id' => $customerId,
                'name' => trim($row->pic_name),
                'email' => $this->nullableText($row->pic_email),
                'phone' => $this->nullableText($row->pic_hpno),
                'is_default' => (bool) $row->isdefault,
                'is_active' => (bool) $row->isactive,
                'legacy_username' => $this->nullableText($row->pic_useracc),
                'legacy_password_present' => filled($row->pic_userpass),
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('contacts');
        }
    }

    private function importCustomerNotes(ConnectionInterface $source): void
    {
        $customers = Customer::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_customernote')->where('customernote_id', '>', 0)->orderBy('customernote_id')->cursor() as $row) {
            if (! $customerId = $customers->get($row->customer_id)) {
                continue;
            }
            CustomerNote::query()->updateOrCreate(['legacy_id' => $row->customernote_id], [
                'customer_id' => $customerId,
                'body' => trim($row->customer_note),
                'created_by' => $users->get($row->createdby),
                'updated_by' => $users->get($row->updatedby),
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('customer_notes');
        }
    }

    private function importCoverage(ConnectionInterface $source): void
    {
        $customers = Customer::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_customer_engineer')->where('customer_engineer_id', '>', 0)->orderBy('customer_engineer_id')->cursor() as $row) {
            $customerId = $customers->get($row->customer_id);
            $userId = $users->get($row->engineer_id);
            if (! $customerId || ! $userId) {
                $this->warn("Coverage {$row->customer_engineer_id} skipped: customer or engineer is missing.");

                continue;
            }
            CustomerEngineerCoverage::query()->updateOrCreate(
                ['legacy_id' => $row->customer_engineer_id],
                ['customer_id' => $customerId, 'user_id' => $userId, 'assigned_by' => $users->get($row->createdby), 'created_at' => $this->date($row->created) ?? now(), 'updated_at' => $this->date($row->updated) ?? now()],
            );
            $this->increment('coverage');
        }
    }

    private function importCases(ConnectionInterface $source): void
    {
        $customers = Customer::query()->whereNotNull('legacy_id')->get()->keyBy('legacy_id');
        $contacts = Contact::query()->whereNotNull('legacy_id')->get()->keyBy('legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_case')->where('case_id', '>', 0)->orderBy('case_id')->cursor() as $row) {
            $customer = $customers->get($row->customer_id);
            $contact = $contacts->get($row->pic_id);
            if (! $customer) {
                $this->warn("Case {$row->case_id} skipped: customer {$row->customer_id} is missing.");

                continue;
            }
            $status = $this->caseStatus((int) $row->status_id, "case {$row->case_id}");
            CaseRecord::query()->updateOrCreate(['legacy_id' => $row->case_id], [
                'case_number' => trim($row->case_docno) ?: trim($row->case_prefix).$row->case_no,
                'document_number' => $this->nullableText($row->case_docno),
                'title' => trim($row->case_title) ?: 'Untitled legacy case',
                'reported_at' => $this->date($row->case_date) ?? $this->date($row->created) ?? now(),
                'customer_id' => $customer->getKey(),
                'contact_id' => $contact?->getKey(),
                'customer_name' => $customer->name,
                'contact_name' => $contact?->name,
                'address' => $this->nullableText($row->case_address),
                'email' => $this->nullableText($row->pic_email),
                'phone' => $this->nullableText($row->pic_contact),
                'customer_visible' => (bool) $row->displaytocustomer,
                'priority' => $this->priority((int) $row->priority_id, "case {$row->case_id}")->value,
                'status' => $status->value,
                'description' => (string) $row->case_description,
                'handler_id' => $users->get($row->handleby_id),
                'acknowledged_at' => $this->date($row->acknowledge_datetime),
                'closed_at' => $status === CaseStatus::Closed ? ($this->date($row->updated) ?? now()) : null,
                'created_by' => $users->get($row->createdby),
                'updated_by' => $users->get($row->updatedby),
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('cases');
        }
    }

    private function importCaseActivities(ConnectionInterface $source): void
    {
        $cases = CaseRecord::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_casefeedback')->where('casefeedback_id', '>', 0)->orderBy('casefeedback_id')->cursor() as $row) {
            if (! $caseId = $cases->get($row->case_id)) {
                continue;
            }
            $isSystem = (bool) $row->issystem;
            $isCustomer = (bool) $row->isshowcustomer;
            CaseActivity::query()->updateOrCreate(['legacy_id' => $row->casefeedback_id], [
                'case_id' => $caseId,
                'type' => $isSystem ? ActivityType::System->value : ($isCustomer ? ActivityType::CustomerReply->value : ActivityType::InternalNote->value),
                'audience' => $isCustomer ? ActivityAudience::Customer->value : ActivityAudience::Internal->value,
                'body' => (string) $row->message,
                'is_important' => (bool) $row->isimportantmsg,
                'is_system' => $isSystem,
                'created_by' => $users->get($row->createdby),
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? $this->date($row->created) ?? now(),
            ]);
            $this->increment('case_activities');
        }
    }

    private function importCaseFollowers(ConnectionInterface $source): void
    {
        $cases = CaseRecord::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_casefollower')->where('casefollower_id', '>', 0)->orderBy('casefollower_id')->cursor() as $row) {
            $caseId = $cases->get($row->case_id);
            $userId = $users->get($row->user_id);
            if (! $caseId || ! $userId) {
                continue;
            }
            CaseFollower::query()->updateOrCreate(['legacy_id' => $row->casefollower_id], [
                'case_id' => $caseId,
                'user_id' => $userId,
                'followed_by' => $users->get($row->createdby),
                'created_at' => $this->date($row->created) ?? now(),
            ]);
            $this->increment('case_followers');
        }
    }

    private function importJobs(ConnectionInterface $source): void
    {
        $customers = Customer::query()->whereNotNull('legacy_id')->get()->keyBy('legacy_id');
        $contacts = Contact::query()->whereNotNull('legacy_id')->get()->keyBy('legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        foreach ($source->table('portal_service')->where('service_id', '>', 0)->orderBy('service_id')->cursor() as $row) {
            $customer = $customers->get($row->customer_id);
            $contact = $contacts->get($row->requestacceptance_pic_id);
            if (! $customer) {
                $this->warn("Job {$row->service_id} skipped: customer {$row->customer_id} is missing.");

                continue;
            }
            $status = JobStatus::tryFrom(trim($row->service_status));
            if ($status === null) {
                $this->warn("Job {$row->service_id} uses unknown status [{$row->service_status}]; mapped to Active.");
                $status = JobStatus::Active;
            }
            $createdBy = $users->get($row->createdby);
            JobSheet::query()->updateOrCreate(['legacy_id' => $row->service_id], [
                'job_number' => trim($row->service_docno) ?: trim($row->service_prefix).$row->service_no,
                'customer_id' => $customer->getKey(),
                'contact_id' => $contact?->getKey(),
                'engineer_id' => $createdBy,
                'customer_name' => $customer->name,
                'contact_name' => trim($row->requestacceptance_pic_name) ?: $contact?->name,
                'address' => $customer->address,
                'email' => trim($row->requestacceptance_pic_email) ?: $contact?->email,
                'phone' => $contact?->phone,
                'service_at' => $this->date($row->service_date) ?? $this->date($row->created),
                'service_type' => ($serviceType = ServiceType::tryFrom(trim($row->service_type)))
                    ? $serviceType->value
                    : $this->unknownServiceType($row->service_type, $row->service_id)->value,
                'status' => $status->value,
                'remarks' => $this->nullableText($row->service_remark),
                'discount_minutes' => max(0, (int) $row->service_disc_min),
                'discount_reason' => $this->nullableText($row->service_disc_reason),
                'acceptance_requested_at' => $this->date($row->requestacceptance_datetime),
                'acceptance_requested_by' => $this->date($row->requestacceptance_datetime) ? $createdBy : null,
                'accepted_at' => $this->date($row->acceptance_acceptdatetime),
                'accepted_by' => $users->get($row->acceptance_by),
                'cancelled_at' => $status === JobStatus::Cancelled ? ($this->date($row->updated) ?? now()) : null,
                'cancelled_by' => $status === JobStatus::Cancelled ? $users->get($row->updatedby) : null,
                'cancellation_reason' => $status === JobStatus::Cancelled ? 'Imported from legacy system' : null,
                'created_by' => $createdBy,
                'updated_by' => $users->get($row->updatedby),
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('jobs');
        }
    }

    private function importJobLinks(ConnectionInterface $source): void
    {
        $jobs = JobSheet::query()->whereNotNull('legacy_id')->get(['id', 'legacy_id', 'status'])->keyBy('legacy_id');
        $cases = CaseRecord::query()->whereNotNull('legacy_id')->get()->keyBy('legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $backup = $source->table('portal_case')->where('case_id', '>', 0)->pluck('backup_status_id', 'case_id');
        foreach ($source->table('portal_servicecase')->where('servicecase', '>', 0)->orderBy('servicecase')->cursor() as $row) {
            $job = $jobs->get($row->service_id);
            $case = $cases->get($row->case_id);
            if (! $job || ! $case) {
                continue;
            }
            $previous = $this->caseStatus((int) ($backup->get($row->case_id) ?: 3), "job link {$row->servicecase}");
            $linkedAt = $this->date($row->created) ?? now();
            $historicalUnlinkedAt = null;
            if (! $job->status->isTerminal()) {
                $alreadyActive = JobCaseLink::query()
                    ->where('case_record_id', $case->getKey())
                    ->whereNotNull('active_case_record_id')
                    ->where('legacy_id', '!=', $row->servicecase)
                    ->exists();
                if ($alreadyActive) {
                    $this->warn("Job link {$row->servicecase} is another active job for case {$row->case_id}; imported as historical without activating it.");
                    $historicalUnlinkedAt = $linkedAt;
                } else {
                    $activeSentinel = $case->getKey();
                }
            }
            JobCaseLink::query()->updateOrCreate(['legacy_id' => $row->servicecase], [
                'job_sheet_id' => $job->getKey(),
                'case_record_id' => $case->getKey(),
                'active_case_record_id' => $activeSentinel ?? null,
                'previous_status' => $previous->value,
                'linked_by' => $users->get($row->createdby),
                'linked_at' => $linkedAt,
                'unlinked_at' => $historicalUnlinkedAt,
                'created_at' => $linkedAt,
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('job_links');
        }
    }

    private function importTimeLogs(ConnectionInterface $source): void
    {
        $jobs = JobSheet::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $users = User::query()->whereNotNull('legacy_id')->pluck('id', 'legacy_id');
        $preservedOpenLogs = $this->preservedOpenTimeLogs($source);
        foreach ($source->table('portal_serviceline')->where('serviceline_id', '>', 0)->orderBy('serviceline_id')->cursor() as $row) {
            $jobId = $jobs->get($row->service_id);
            $userId = $users->get($row->createdby);
            $start = $this->date($row->startdatetime);
            $end = $this->date($row->enddatetime);
            if (! $jobId || ! $userId || ! $start) {
                $this->warn("Time log {$row->serviceline_id} skipped: job, user or start is missing.");

                continue;
            }
            $runningUserId = null;
            if ($end === null) {
                if (($preservedOpenLogs[(int) $row->createdby] ?? null) === (int) $row->serviceline_id) {
                    $runningUserId = $userId;
                } else {
                    $end = $this->date($row->updated);
                    if ($end === null || ! $end->greaterThan($start)) {
                        $end = $start->addMinute();
                    }
                    $this->warn("Time log {$row->serviceline_id} was an older duplicate open timer and was closed during import; the newest timer for the user remains running.");
                }
            }
            $minutes = null;
            if ($end && $end->greaterThan($start)) {
                $minutes = (int) floor($start->diffInSeconds($end) / 60);
            }
            TimeLog::query()->updateOrCreate(['legacy_id' => $row->serviceline_id], [
                'job_sheet_id' => $jobId,
                'user_id' => $userId,
                'running_user_id' => $runningUserId,
                'started_at' => $start,
                'ended_at' => $end,
                'duration_minutes' => $minutes,
                'remark' => $this->nullableText($row->serviceline_remark),
                'created_by' => $users->get($row->createdby),
                'updated_by' => $users->get($row->updatedby),
                'created_at' => $this->date($row->created) ?? now(),
                'updated_at' => $this->date($row->updated) ?? now(),
            ]);
            $this->increment('time_logs');
        }
    }

    private function recalculateJobs(): void
    {
        JobSheet::query()->whereNotNull('legacy_id')->withSum('timeLogs', 'duration_minutes')->each(function (JobSheet $job): void {
            $actual = (int) ($job->time_logs_sum_duration_minutes ?? 0);
            $discount = min($job->discount_minutes, $actual);
            $reason = $discount > 0 ? ($job->discount_reason ?: 'Imported legacy discount') : null;
            $summary = $this->billing->calculate($job->service_type, $actual, $discount, $reason);
            $job->forceFill([
                'actual_minutes' => $summary->actualMinutes,
                'billable_minutes' => $summary->billableMinutes,
                'discount_minutes' => $discount,
                'discount_reason' => $reason,
            ])->save();
        });
    }

    private function validateSource(ConnectionInterface $source): void
    {
        $validValues = [
            ['portal_user', 'user_position', [1, 2, 3]],
            ['portal_case', 'status_id', range(1, 8)],
            ['portal_case', 'priority_id', [1, 2, 3, 4]],
            ['portal_service', 'service_status', array_column(JobStatus::cases(), 'value')],
            ['portal_service', 'service_type', array_column(ServiceType::cases(), 'value')],
        ];
        foreach ($validValues as [$table, $column, $allowed]) {
            $unknown = $source->table($table)
                ->where($this->sourceKey($table), '>', 0)
                ->whereNotIn($column, $allowed)
                ->distinct()
                ->pluck($column)
                ->map(static fn (mixed $value): string => (string) $value)
                ->all();
            if ($unknown !== []) {
                $this->warn("{$table}.{$column} contains unsupported value(s): ".implode(', ', $unknown).'. These rows use documented fallback mappings.');
            }
        }

        $dateColumns = [
            'portal_user' => ['lastlogin'],
            'portal_customergroup' => ['created', 'updated'],
            'portal_customer' => ['created', 'updated'],
            'portal_pic' => ['created', 'updated'],
            'portal_customernote' => ['created', 'updated'],
            'portal_customer_engineer' => ['created', 'updated'],
            'portal_case' => ['case_date', 'acknowledge_datetime', 'created', 'updated'],
            'portal_casefeedback' => ['created', 'updated'],
            'portal_casefollower' => ['created'],
            'portal_service' => ['service_date', 'requestacceptance_datetime', 'acceptance_acceptdatetime', 'created', 'updated'],
            'portal_servicecase' => ['created', 'updated'],
            'portal_serviceline' => ['startdatetime', 'enddatetime', 'created', 'updated'],
        ];
        foreach ($dateColumns as $table => $columns) {
            $key = $this->sourceKey($table);
            foreach ($source->table($table)->where($key, '>', 0)->select(array_merge([$key], $columns))->cursor() as $row) {
                foreach ($columns as $column) {
                    if (str_starts_with((string) $row->{$column}, '0000-00-00') && in_array($column, ['case_date', 'service_date', 'startdatetime', 'created'], true)) {
                        $this->warn("{$table} {$row->{$key}} has a zero {$column}; the importer will use a documented fallback or skip a row that cannot be timed.");
                    }
                    if ($this->invalidDate($row->{$column})) {
                        $this->warn("{$table} {$row->{$key}} has invalid {$column} [{$row->{$column}}]; the importer will use a documented fallback or leave it empty.");
                    }
                }
            }
        }

        $foreignKeys = [
            ['portal_pic', 'customer_id', 'portal_customer', 'customer_id', 'contacts'],
            ['portal_customer_engineer', 'customer_id', 'portal_customer', 'customer_id', 'coverage customer'],
            ['portal_customer_engineer', 'engineer_id', 'portal_user', 'user_id', 'coverage engineer'],
            ['portal_case', 'customer_id', 'portal_customer', 'customer_id', 'cases'],
            ['portal_casefeedback', 'case_id', 'portal_case', 'case_id', 'case activities'],
            ['portal_casefollower', 'case_id', 'portal_case', 'case_id', 'case followers'],
            ['portal_casefollower', 'user_id', 'portal_user', 'user_id', 'case follower users'],
            ['portal_service', 'customer_id', 'portal_customer', 'customer_id', 'jobs'],
            ['portal_servicecase', 'service_id', 'portal_service', 'service_id', 'job links'],
            ['portal_servicecase', 'case_id', 'portal_case', 'case_id', 'job-link cases'],
            ['portal_serviceline', 'service_id', 'portal_service', 'service_id', 'time logs'],
            ['portal_serviceline', 'createdby', 'portal_user', 'user_id', 'time-log users'],
        ];
        foreach ($foreignKeys as [$table, $column, $parent, $parentKey, $label]) {
            $missing = $source->table($table)
                ->leftJoin($parent, "{$parent}.{$parentKey}", '=', "{$table}.{$column}")
                ->where("{$table}.{$this->sourceKey($table)}", '>', 0)
                ->where("{$table}.{$column}", '>', 0)
                ->whereNull("{$parent}.{$parentKey}")
                ->count();
            if ($missing > 0) {
                $this->warn("{$missing} {$label} row(s) reference missing source records and will be skipped or imported without the optional relation.");
            }
        }

        $this->preservedOpenTimeLogs($source);
    }

    /** @return array<int, int> map of legacy user id to the one open timer retained */
    private function preservedOpenTimeLogs(ConnectionInterface $source): array
    {
        $openByUser = [];
        foreach ($source->table('portal_serviceline')->where('serviceline_id', '>', 0)->orderBy('serviceline_id')->cursor() as $row) {
            $start = $this->date($row->startdatetime);
            if ($start === null || $this->date($row->enddatetime) !== null || (int) $row->createdby <= 0) {
                continue;
            }
            $openByUser[(int) $row->createdby][] = ['id' => (int) $row->serviceline_id, 'start' => $start];
        }

        $preserved = [];
        foreach ($openByUser as $userId => $logs) {
            usort($logs, static fn (array $left, array $right): int => [$left['start']->getTimestamp(), $left['id']] <=> [$right['start']->getTimestamp(), $right['id']]);
            $newest = end($logs);
            $preserved[$userId] = $newest['id'];
            if (count($logs) > 1) {
                $logIds = array_column($logs, 'id');
                $this->warn('Legacy user '.$userId.' has '.count($logs).' open timers ('.implode(', ', $logIds).'); only the newest by start time is retained as running.');
            }
        }

        return $preserved;
    }

    private function invalidDate(mixed $value): bool
    {
        if (blank($value) || str_starts_with((string) $value, '0000-00-00')) {
            return false;
        }

        try {
            CarbonImmutable::parse((string) $value, config('app.display_timezone'));

            return false;
        } catch (Throwable) {
            return true;
        }
    }

    private function unknownRole(int $id, string $context): Role
    {
        $this->warn("Legacy {$context} uses unknown role {$id}; mapped to Engineer.");

        return Role::Engineer;
    }

    private function unknownCaseStatus(int $id, string $context): CaseStatus
    {
        $this->warn("Legacy {$context} uses unknown case status {$id}; mapped to Open.");

        return CaseStatus::Open;
    }

    private function unknownPriority(int $id, string $context): Priority
    {
        $this->warn("Legacy {$context} uses unknown priority {$id}; mapped to Normal.");

        return Priority::Normal;
    }

    private function unknownServiceType(mixed $value, mixed $jobId): ServiceType
    {
        $this->warn("Legacy job {$jobId} uses unknown service type [{$value}]; mapped to Remote.");

        return ServiceType::Remote;
    }

    private function role(int $id, string $context = 'user'): Role
    {
        return match ($id) {
            1 => Role::Admin,
            2 => Role::Manager,
            3 => Role::Engineer,
            default => $this->unknownRole($id, $context),
        };
    }

    private function caseStatus(int $id, string $context = 'case'): CaseStatus
    {
        return match ($id) {
            1 => CaseStatus::Open,
            2 => CaseStatus::Acknowledged,
            3 => CaseStatus::InProgress,
            4 => CaseStatus::OnHold,
            5 => CaseStatus::PendingCustomer,
            6 => CaseStatus::Pending,
            7 => CaseStatus::Complete,
            8 => CaseStatus::Closed,
            default => $this->unknownCaseStatus($id, $context),
        };
    }

    private function priority(int $id, string $context = 'case'): Priority
    {
        return match ($id) {
            1 => Priority::Low,
            2 => Priority::Normal,
            3 => Priority::High,
            4 => Priority::Urgent,
            default => $this->unknownPriority($id, $context),
        };
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (blank($value) || str_starts_with((string) $value, '0000-00-00')) {
            return null;
        }
        try {
            return CarbonImmutable::parse((string) $value, config('app.display_timezone'))->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function nullableText(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function increment(string $key): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }

    private function warn(string $warning): void
    {
        if (count($this->warnings) < 200 && ! in_array($warning, $this->warnings, true)) {
            $this->warnings[] = $warning;
        }
    }
}
