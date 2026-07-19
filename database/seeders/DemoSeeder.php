<?php

namespace Database\Seeders;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\Identity\Enums\Role;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\CaseActivity;
use App\Models\CaseFollower;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Database\Seeder;
use LogicException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Demo data can only be seeded in local or testing environments.');
        }

        if (User::query()->whereIn('username', ['admin', 'manager', 'engineer'])->exists()) {
            throw new LogicException('Demo accounts already exist; refusing to reset their fixed demo passwords.');
        }

        $admin = $this->user('admin', 'Avery Tan', Role::Admin, 'avery@example.test');
        $manager = $this->user('manager', 'Maya Lim', Role::Manager, 'maya@example.test');
        $engineer = $this->user('engineer', 'Noah Lee', Role::Engineer, 'noah@example.test');

        $group = CustomerGroup::query()->firstOrCreate(['name' => 'Managed support'], ['is_active' => true, 'sort_order' => 10]);
        $customer = Customer::query()->firstOrCreate(['name' => 'Northstar Manufacturing'], [
            'group_id' => $group->getKey(),
            'address' => "18 Jalan Industri 4\nJohor Bahru, Johor",
            'phone' => '+60 7-555 0188',
            'preferred_handler_id' => $engineer->getKey(),
            'is_active' => true,
        ]);
        $contact = Contact::query()->firstOrCreate(['customer_id' => $customer->getKey(), 'name' => 'Rina Lim'], [
            'email' => 'rina@northstar.example',
            'phone' => '+60 12-555 0142',
            'is_default' => true,
            'is_active' => true,
        ]);

        $cases = collect([
            ['CASE-DEMO-1001', 'Warehouse Wi-Fi drops intermittently', Priority::Urgent, CaseStatus::InProgress, now()->subHours(5)],
            ['CASE-DEMO-1002', 'New finance workstation setup', Priority::Normal, CaseStatus::PendingCustomer, now()->subDays(2)],
            ['CASE-DEMO-1003', 'Backup verification for file server', Priority::High, CaseStatus::Complete, now()->subDay()],
            ['CASE-DEMO-1004', 'Printer queue unavailable on level two', Priority::Normal, CaseStatus::Acknowledged, now()->subHours(20)],
        ])->map(function (array $data) use ($admin, $contact, $customer, $engineer): CaseRecord {
            $case = CaseRecord::query()->updateOrCreate(['case_number' => $data[0]], [
                'title' => $data[1],
                'reported_at' => $data[4],
                'customer_id' => $customer->getKey(),
                'contact_id' => $contact->getKey(),
                'customer_name' => $customer->name,
                'contact_name' => $contact->name,
                'address' => $customer->address,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'customer_visible' => true,
                'priority' => $data[2],
                'status' => $data[3],
                'description' => 'Customer reported an operational issue. Confirm scope, record actions, and keep the next owner explicit.',
                'handler_id' => $engineer->getKey(),
                'acknowledged_at' => $data[4]->copy()->addMinutes(18),
                'created_by' => $admin->getKey(),
                'updated_by' => $engineer->getKey(),
            ]);
            CaseActivity::query()->firstOrCreate(['case_id' => $case->getKey(), 'body' => 'Initial triage completed; monitoring the next recurrence.'], [
                'type' => ActivityType::InternalNote,
                'audience' => ActivityAudience::Internal,
                'is_important' => $data[2] === Priority::Urgent,
                'is_system' => false,
                'created_by' => $engineer->getKey(),
            ]);

            return $case;
        });

        CaseFollower::query()->firstOrCreate(
            ['case_id' => $cases[0]->getKey(), 'user_id' => $admin->getKey()],
            ['followed_by' => $admin->getKey(), 'last_seen_at' => now()],
        );

        $activeJob = JobSheet::query()->updateOrCreate(['job_number' => 'JS-DEMO-2001'], [
            'customer_id' => $customer->getKey(), 'contact_id' => $contact->getKey(), 'engineer_id' => $admin->getKey(),
            'customer_name' => $customer->name, 'contact_name' => $contact->name, 'address' => $customer->address,
            'email' => $contact->email, 'phone' => $contact->phone, 'service_at' => now(), 'service_type' => ServiceType::Onsite,
            'status' => JobStatus::Active, 'remarks' => 'Network survey and access-point validation.', 'created_by' => $admin->getKey(), 'updated_by' => $admin->getKey(),
        ]);
        TimeLog::query()->firstOrCreate(['job_sheet_id' => $activeJob->getKey(), 'user_id' => $admin->getKey(), 'ended_at' => null], [
            'running_user_id' => $admin->getKey(), 'started_at' => now()->subMinutes(42), 'created_by' => $admin->getKey(), 'updated_by' => $admin->getKey(),
        ]);

        $pendingJob = JobSheet::query()->updateOrCreate(['job_number' => 'JS-DEMO-2002'], [
            'customer_id' => $customer->getKey(), 'contact_id' => $contact->getKey(), 'engineer_id' => $engineer->getKey(),
            'customer_name' => $customer->name, 'contact_name' => $contact->name, 'address' => $customer->address,
            'email' => $contact->email, 'phone' => $contact->phone, 'service_at' => now()->subDay(), 'service_type' => ServiceType::Remote,
            'status' => JobStatus::PendingAcceptance, 'actual_minutes' => 76, 'billable_minutes' => 90,
            'acceptance_requested_at' => now()->subHours(3), 'acceptance_requested_by' => $engineer->getKey(),
            'created_by' => $engineer->getKey(), 'updated_by' => $engineer->getKey(),
        ]);
        JobCaseLink::query()->firstOrCreate(['job_sheet_id' => $pendingJob->getKey(), 'case_record_id' => $cases[2]->getKey()], [
            'previous_status' => CaseStatus::Acknowledged, 'linked_by' => $engineer->getKey(), 'linked_at' => now()->subDay(),
        ]);
        TimeLog::query()->firstOrCreate(['job_sheet_id' => $pendingJob->getKey(), 'user_id' => $engineer->getKey(), 'started_at' => now()->subDay()->setTime(10, 0)], [
            'ended_at' => now()->subDay()->setTime(11, 16), 'duration_minutes' => 76, 'remark' => 'Verified backup set and completed a restore test.',
            'created_by' => $engineer->getKey(), 'updated_by' => $engineer->getKey(),
        ]);
    }

    private function user(string $username, string $name, Role $role, string $email): User
    {
        return User::query()->updateOrCreate(['username' => $username], [
            'name' => $name,
            'email' => $email,
            'password' => 'SupportDemo123!',
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
