<?php

namespace Database\Seeders;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\CaseTransition;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\JobSheet;
use App\Models\JobTransition;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class VolumeDemoSeeder extends Seeder
{
    private const CUSTOMER_LEGACY_BASE = 9_900_000;

    private const CONTACT_LEGACY_BASE = 9_910_000;

    private const CASE_LEGACY_BASE = 9_920_000;

    private const JOB_LEGACY_BASE = 9_930_000;

    private const CASE_ACTIVITY_LEGACY_BASE = 9_940_000;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Volume demo data can only be seeded in local or testing environments.');
        }

        $users = User::query()->where('is_active', true)->orderBy('id')->get();

        if ($users->isEmpty()) {
            throw new LogicException('Create at least one active user before running VolumeDemoSeeder.');
        }

        $group = CustomerGroup::query()->active()->orderBy('sort_order')->first()
            ?? CustomerGroup::query()->create([
                'name' => 'Managed support',
                'is_active' => true,
                'sort_order' => 10,
            ]);

        DB::transaction(function () use ($group, $users): void {
            $customers = collect($this->companies())->map(function (array $company, int $index) use ($group, $users): Customer {
                $position = $index + 1;
                $handler = $users[$index % $users->count()];
                $customer = Customer::query()->updateOrCreate(
                    ['legacy_id' => self::CUSTOMER_LEGACY_BASE + $position],
                    [
                        'group_id' => $group->getKey(),
                        'name' => $company['name'],
                        'address' => $company['address'],
                        'phone' => sprintf('+60 %d-55%02d %04d', $position % 2 === 0 ? 3 : 7, $position, 1000 + $position),
                        'preferred_handler_id' => $handler->getKey(),
                        'is_active' => true,
                    ],
                );

                Contact::query()->updateOrCreate(
                    ['legacy_id' => self::CONTACT_LEGACY_BASE + $position],
                    [
                        'customer_id' => $customer->getKey(),
                        'name' => $company['contact'],
                        'email' => sprintf('%s@%s.example', $company['email_name'], $company['email_domain']),
                        'phone' => sprintf('+60 12-6%02d %04d', $position, 2000 + $position),
                        'mobile' => sprintf('+60 17-7%02d %04d', $position, 3000 + $position),
                        'is_default' => true,
                        'is_active' => true,
                    ],
                );

                return $customer;
            });

            $this->seedCases($customers, $users);
            $this->seedJobs($customers, $users);
        });
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @param  Collection<int, User>  $users
     * @return Collection<int, CaseRecord>
     */
    private function seedCases($customers, $users)
    {
        $statuses = [
            CaseStatus::Open,
            CaseStatus::Acknowledged,
            CaseStatus::InProgress,
            CaseStatus::PendingCustomer,
            CaseStatus::OnHold,
            CaseStatus::Complete,
            CaseStatus::Closed,
            CaseStatus::Pending,
        ];
        $priorities = [Priority::Normal, Priority::High, Priority::Low, Priority::Urgent];
        $titles = $this->caseTitles();

        return collect(range(1, 50))->map(function (int $position) use ($customers, $priorities, $statuses, $titles, $users): CaseRecord {
            $customer = $customers[($position - 1) % $customers->count()];
            $contact = $customer->contacts()->where('is_default', true)->firstOrFail();
            $handler = $users[($position - 1) % $users->count()];
            $creator = $users[$position % $users->count()];
            $status = $statuses[($position - 1) % count($statuses)];
            $priority = $priorities[($position - 1) % count($priorities)];
            $reportedAt = now()->subHours(($position * 5) + ($position % 4));
            $acknowledgedAt = $status === CaseStatus::Open ? null : $reportedAt->copy()->addMinutes(12 + ($position % 35));
            $closedAt = $status === CaseStatus::Closed ? $reportedAt->copy()->addHours(4 + ($position % 18)) : null;
            $legacyId = self::CASE_LEGACY_BASE + $position;

            $case = CaseRecord::query()->firstOrNew(['legacy_id' => $legacyId]);
            $case->fill([
                'case_number' => $case->exists ? $case->case_number : 'PENDING-VOLUME-'.$position,
                'document_number' => sprintf('REF-%s-%04d', now()->format('ym'), $position),
                'title' => $titles[$position - 1],
                'reported_at' => $reportedAt,
                'customer_id' => $customer->getKey(),
                'contact_id' => $contact->getKey(),
                'customer_name' => $customer->name,
                'contact_name' => $contact->name,
                'address' => $customer->address,
                'email' => $contact->email,
                'phone' => $contact->phone ?? $contact->mobile ?? $customer->phone,
                'customer_visible' => true,
                'priority' => $priority,
                'status' => $status,
                'description' => $this->caseDescription($position, $customer->name),
                'handler_id' => $handler->getKey(),
                'acknowledged_at' => $acknowledgedAt,
                'closed_at' => $closedAt,
                'created_by' => $creator->getKey(),
                'updated_by' => $handler->getKey(),
                'created_at' => $reportedAt,
                'updated_at' => $closedAt ?? $reportedAt->copy()->addHours(1 + ($position % 9)),
            ]);
            $case->save();
            $case->forceFill([
                'case_number' => sprintf('CASE-%s-%06d', now()->format('Ym'), $case->getKey()),
                'updated_at' => $closedAt ?? $reportedAt->copy()->addHours(1 + ($position % 9)),
            ])->saveQuietly();

            CaseTransition::query()->firstOrCreate(
                [
                    'case_id' => $case->getKey(),
                    'from_status' => null,
                    'to_status' => $status,
                ],
                [
                    'actor_id' => $creator->getKey(),
                    'reason' => 'Initial volume demo state.',
                    'context' => ['handler_id' => $handler->getKey()],
                    'created_at' => $reportedAt,
                ],
            );

            CaseActivity::query()->updateOrCreate(
                ['legacy_id' => self::CASE_ACTIVITY_LEGACY_BASE + $position],
                [
                    'case_id' => $case->getKey(),
                    'type' => ActivityType::System,
                    'audience' => ActivityAudience::Internal,
                    'body' => "Case created and assigned to {$handler->name}.",
                    'is_important' => $priority === Priority::Urgent,
                    'is_system' => true,
                    'created_by' => $creator->getKey(),
                    'created_at' => $reportedAt,
                    'updated_at' => $reportedAt,
                ],
            );

            return $case->fresh() ?? $case;
        });
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @param  Collection<int, User>  $users
     */
    private function seedJobs($customers, $users): void
    {
        $statuses = [
            JobStatus::Active,
            JobStatus::Active,
            JobStatus::PendingAcceptance,
            JobStatus::Accepted,
            JobStatus::Cancelled,
        ];
        $remarks = $this->jobRemarks();

        foreach (range(1, 50) as $position) {
            $customer = $customers[($position - 1) % $customers->count()];
            $contact = $customer->contacts()->where('is_default', true)->firstOrFail();
            $engineer = $users[($position - 1) % $users->count()];
            $creator = $users[$position % $users->count()];
            $status = $statuses[($position - 1) % count($statuses)];
            $serviceType = $position % 2 === 0 ? ServiceType::Remote : ServiceType::Onsite;
            $createdAt = now()->subDays(($position % 24) + 5)->subHours($position % 8);
            $serviceAt = $createdAt->copy()->addDays(1 + ($position % 4))->setTime(9 + ($position % 8), ($position % 4) * 15);
            $actualMinutes = in_array($status, [JobStatus::PendingAcceptance, JobStatus::Accepted], true)
                ? 55 + (($position * 13) % 150)
                : 0;
            $billableMinutes = $actualMinutes === 0
                ? 0
                : max($serviceType->minimumMinutes(), (int) (ceil($actualMinutes / 15) * 15));
            $acceptanceRequestedAt = in_array($status, [JobStatus::PendingAcceptance, JobStatus::Accepted], true)
                ? $serviceAt->copy()->addMinutes($actualMinutes + 15)
                : null;
            $acceptedAt = $status === JobStatus::Accepted ? $acceptanceRequestedAt?->copy()->addHours(3) : null;
            $cancelledAt = $status === JobStatus::Cancelled ? $createdAt->copy()->addHours(2 + ($position % 5)) : null;
            $legacyId = self::JOB_LEGACY_BASE + $position;

            $job = JobSheet::query()->firstOrNew(['legacy_id' => $legacyId]);
            $job->fill([
                'job_number' => $job->exists ? $job->job_number : 'TMP-VOLUME-'.$position,
                'customer_id' => $customer->getKey(),
                'contact_id' => $contact->getKey(),
                'engineer_id' => $engineer->getKey(),
                'customer_name' => $customer->name,
                'contact_name' => $contact->name,
                'address' => $customer->address,
                'email' => $contact->email,
                'phone' => $contact->phone ?? $contact->mobile ?? $customer->phone,
                'service_at' => $serviceAt,
                'service_type' => $serviceType,
                'status' => $status,
                'remarks' => $remarks[($position - 1) % count($remarks)],
                'actual_minutes' => $actualMinutes,
                'billable_minutes' => $billableMinutes,
                'discount_minutes' => 0,
                'discount_reason' => null,
                'acceptance_requested_at' => $acceptanceRequestedAt,
                'acceptance_requested_by' => $acceptanceRequestedAt === null ? null : $engineer->getKey(),
                'accepted_at' => $acceptedAt,
                'accepted_by' => $acceptedAt === null ? null : $creator->getKey(),
                'cancelled_at' => $cancelledAt,
                'cancelled_by' => $cancelledAt === null ? null : $creator->getKey(),
                'cancellation_reason' => $cancelledAt === null ? null : 'Customer requested a revised service date.',
                'created_by' => $creator->getKey(),
                'updated_by' => $engineer->getKey(),
                'created_at' => $createdAt,
                'updated_at' => $acceptedAt ?? $cancelledAt ?? $acceptanceRequestedAt ?? $createdAt->copy()->addHours(1),
            ]);
            $job->save();
            $job->forceFill([
                'job_number' => sprintf('JS-%s-%06d', now()->format('Y'), $job->getKey()),
                'created_at' => $createdAt,
                'updated_at' => $acceptedAt ?? $cancelledAt ?? $acceptanceRequestedAt ?? $createdAt->copy()->addHours(1),
            ])->saveQuietly();

            JobTransition::query()->firstOrCreate(
                [
                    'job_sheet_id' => $job->getKey(),
                    'from_status' => null,
                    'to_status' => JobStatus::Active,
                    'event' => 'job.created',
                ],
                [
                    'actor_id' => $creator->getKey(),
                    'metadata' => ['source' => 'volume-demo'],
                    'occurred_at' => $createdAt,
                ],
            );

            if (in_array($status, [JobStatus::PendingAcceptance, JobStatus::Accepted], true)) {
                JobTransition::query()->firstOrCreate(
                    [
                        'job_sheet_id' => $job->getKey(),
                        'from_status' => JobStatus::Active,
                        'to_status' => JobStatus::PendingAcceptance,
                        'event' => 'job.acceptance_requested',
                    ],
                    [
                        'actor_id' => $engineer->getKey(),
                        'occurred_at' => $acceptanceRequestedAt,
                    ],
                );
            }

            if ($status === JobStatus::Accepted) {
                JobTransition::query()->firstOrCreate(
                    [
                        'job_sheet_id' => $job->getKey(),
                        'from_status' => JobStatus::PendingAcceptance,
                        'to_status' => JobStatus::Accepted,
                        'event' => 'job.accepted',
                    ],
                    [
                        'actor_id' => $creator->getKey(),
                        'occurred_at' => $acceptedAt,
                    ],
                );
            }

            if ($status === JobStatus::Cancelled) {
                JobTransition::query()->firstOrCreate(
                    [
                        'job_sheet_id' => $job->getKey(),
                        'from_status' => JobStatus::Active,
                        'to_status' => JobStatus::Cancelled,
                        'event' => 'job.cancelled',
                    ],
                    [
                        'actor_id' => $creator->getKey(),
                        'reason' => $job->cancellation_reason,
                        'occurred_at' => $cancelledAt,
                    ],
                );
            }
        }
    }

    /** @return array<int, array{name: string, contact: string, email_name: string, email_domain: string, address: string}> */
    private function companies(): array
    {
        return [
            ['name' => 'Asterline Logistics', 'contact' => 'Daniel Wong', 'email_name' => 'daniel', 'email_domain' => 'asterline', 'address' => "12 Jalan Perindustrian 3\nShah Alam, Selangor"],
            ['name' => 'Bluepeak Foods', 'contact' => 'Marcus Lee', 'email_name' => 'marcus', 'email_domain' => 'bluepeak', 'address' => "8 Persiaran Teknologi\nPetaling Jaya, Selangor"],
            ['name' => 'Cedar Works Engineering', 'contact' => 'Hafiz Rahman', 'email_name' => 'hafiz', 'email_domain' => 'cedarworks', 'address' => "31 Jalan Permas 10\nJohor Bahru, Johor"],
            ['name' => 'Delta Harbor Marine', 'contact' => 'Adrian Goh', 'email_name' => 'adrian', 'email_domain' => 'deltaharbor', 'address' => "6 Lebuh Sungai Pinang\nGeorge Town, Penang"],
            ['name' => 'Evergreen Precision', 'contact' => 'Kelvin Tan', 'email_name' => 'kelvin', 'email_domain' => 'evergreenprecision', 'address' => "22 Jalan Industri Ringan\nIpoh, Perak"],
            ['name' => 'Fieldstone Retail', 'contact' => 'Imran Shah', 'email_name' => 'imran', 'email_domain' => 'fieldstone', 'address' => "17 Jalan Tun Razak\nKuala Lumpur"],
            ['name' => 'Granite Bay Services', 'contact' => 'Jonathan Lim', 'email_name' => 'jonathan', 'email_domain' => 'granitebay', 'address' => "4 Jalan Dato Keramat\nGeorge Town, Penang"],
            ['name' => 'Harborlight Medical', 'contact' => 'Faizal Karim', 'email_name' => 'faizal', 'email_domain' => 'harborlight', 'address' => "29 Jalan Hospital\nKuantan, Pahang"],
            ['name' => 'Ironwood Fabrication', 'contact' => 'Raymond Chia', 'email_name' => 'raymond', 'email_domain' => 'ironwood', 'address' => "16 Jalan Kilang 2\nKlang, Selangor"],
            ['name' => 'Juniper Learning Centre', 'contact' => 'Arif Ismail', 'email_name' => 'arif', 'email_domain' => 'juniperlearning', 'address' => "11 Jalan Pendidikan\nSeremban, Negeri Sembilan"],
            ['name' => 'Keystone Auto Parts', 'contact' => 'Vincent Ng', 'email_name' => 'vincent', 'email_domain' => 'keystoneauto', 'address' => "25 Jalan Tampoi\nJohor Bahru, Johor"],
            ['name' => 'Lakeshore Hospitality', 'contact' => 'Bryan Teo', 'email_name' => 'bryan', 'email_domain' => 'lakeshore', 'address' => "9 Persiaran Tasik\nPutrajaya"],
            ['name' => 'Meridian Office Systems', 'contact' => 'Amir Hakim', 'email_name' => 'amir', 'email_domain' => 'meridianoffice', 'address' => "20 Jalan Sultan Ismail\nKuala Lumpur"],
            ['name' => 'Noble Crest Trading', 'contact' => 'Jason Ong', 'email_name' => 'jason', 'email_domain' => 'noblecrest', 'address' => "14 Jalan Bukit Minyak\nBukit Mertajam, Penang"],
            ['name' => 'Oakridge Construction', 'contact' => 'Syafiq Roslan', 'email_name' => 'syafiq', 'email_domain' => 'oakridge', 'address' => "33 Jalan Rasah\nSeremban, Negeri Sembilan"],
            ['name' => 'Pinnacle Cold Chain', 'contact' => 'Nicholas Low', 'email_name' => 'nicholas', 'email_domain' => 'pinnaclecold', 'address' => "5 Jalan Pelabuhan Barat\nPort Klang, Selangor"],
            ['name' => 'Quartzline Analytics', 'contact' => 'Ethan Ho', 'email_name' => 'ethan', 'email_domain' => 'quartzline', 'address' => "18 Jalan Kerinchi\nKuala Lumpur"],
            ['name' => 'Redwood Packaging', 'contact' => 'Khairul Anwar', 'email_name' => 'khairul', 'email_domain' => 'redwoodpack', 'address' => "27 Jalan Perusahaan\nAlor Setar, Kedah"],
            ['name' => 'Summit Agro Supply', 'contact' => 'Darren Yap', 'email_name' => 'darren', 'email_domain' => 'summitagro', 'address' => "7 Jalan Langgar\nAlor Setar, Kedah"],
            ['name' => 'Timberlane Furnishings', 'contact' => 'Azlan Musa', 'email_name' => 'azlan', 'email_domain' => 'timberlane', 'address' => "19 Jalan Muar\nBatu Pahat, Johor"],
            ['name' => 'Union Square Pharmacy', 'contact' => 'Jeremy Koh', 'email_name' => 'jeremy', 'email_domain' => 'unionsquare', 'address' => "3 Jalan Merdeka\nMelaka"],
            ['name' => 'Vista Ridge Security', 'contact' => 'Faris Zainal', 'email_name' => 'faris', 'email_domain' => 'vistaridge', 'address' => "21 Jalan Ampang\nKuala Lumpur"],
            ['name' => 'Westbridge Textiles', 'contact' => 'Samuel Chan', 'email_name' => 'samuel', 'email_domain' => 'westbridge', 'address' => "15 Jalan Lahat\nIpoh, Perak"],
            ['name' => 'Xenon Digital Labs', 'contact' => 'Iqbal Nordin', 'email_name' => 'iqbal', 'email_domain' => 'xenondigital', 'address' => "10 Persiaran Multimedia\nCyberjaya, Selangor"],
            ['name' => 'Yellowfin Aquaculture', 'contact' => 'Aaron Lau', 'email_name' => 'aaron', 'email_domain' => 'yellowfin', 'address' => "24 Jalan Pantai\nKuala Terengganu, Terengganu"],
            ['name' => 'Zenith Print House', 'contact' => 'Rizal Hamid', 'email_name' => 'rizal', 'email_domain' => 'zenithprint', 'address' => "13 Jalan Chan Sow Lin\nKuala Lumpur"],
            ['name' => 'Aurora Care Network', 'contact' => 'Desmond Foo', 'email_name' => 'desmond', 'email_domain' => 'auroracare', 'address' => "28 Jalan Masjid Negeri\nGeorge Town, Penang"],
            ['name' => 'Brookfield Components', 'contact' => 'Nabil Salleh', 'email_name' => 'nabil', 'email_domain' => 'brookfield', 'address' => "32 Jalan Pasir Gudang\nJohor Bahru, Johor"],
            ['name' => 'Crescent City Supplies', 'contact' => 'Alvin Chew', 'email_name' => 'alvin', 'email_domain' => 'crescentcity', 'address' => "2 Jalan Tuanku Munawir\nSeremban, Negeri Sembilan"],
            ['name' => 'Driftwood Creative Studio', 'contact' => 'Zulkifli Omar', 'email_name' => 'zulkifli', 'email_domain' => 'driftwood', 'address' => "26 Jalan SS 15\nSubang Jaya, Selangor"],
        ];
    }

    /** @return array<int, string> */
    private function caseTitles(): array
    {
        return [
            'Reception Wi-Fi authentication failure', 'Shared drive intermittently unavailable', 'New employee laptop provisioning',
            'Warehouse barcode scanner disconnects', 'Email delivery delayed for external recipients', 'Printer queue stalled on finance floor',
            'VPN access request for remote staff', 'Nightly backup job completed with warnings', 'Meeting room display has no signal',
            'Inventory terminal running unusually slowly', 'Password reset loop in customer portal', 'Network cabinet temperature alert',
            'Microsoft 365 licence reassignment', 'Firewall rule required for vendor access', 'File server storage threshold reached',
            'VoIP handset cannot register', 'Endpoint protection agent out of date', 'Accounting application update required',
            'Remote desktop session disconnects', 'Branch office internet packet loss', 'NAS snapshot verification request',
            'Visitor Wi-Fi captive portal error', 'Workstation blue screen after update', 'Email mailbox nearing quota',
            'CCTV monitoring client cannot connect', 'ERP report export timing out', 'New network point activation',
            'Multi-factor authentication enrollment', 'Document scanner sends blank pages', 'Switch port showing excessive errors',
            'Cloud backup restore validation', 'Antivirus quarantine review', 'Slow file transfer between departments',
            'Mobile email profile configuration', 'Database service memory alert', 'Reception PC replacement preparation',
            'Guest account expired unexpectedly', 'Patch deployment pending restart', 'Website SSL certificate renewal check',
            'Shared calendar permission request', 'Wireless access point offline', 'Server UPS battery warning',
            'New branch connectivity planning', 'Supplier portal browser compatibility', 'Laptop docking station not detected',
            'Monthly backup retention review', 'Network performance baseline request', 'DNS resolution intermittent',
            'Laptop encryption recovery key request', 'Core switch configuration backup',
        ];
    }

    private function caseDescription(int $position, string $customerName): string
    {
        return "{$customerName} reported this service issue through the support desk. Validate the impact, document the corrective work, and confirm the next owner. Volume reference {$position}.";
    }

    /** @return array<int, string> */
    private function jobRemarks(): array
    {
        return [
            'Diagnose the reported issue and record all configuration changes.',
            'Complete preventive maintenance and verify the customer checklist.',
            'Review connectivity, update affected endpoints, and run a handover test.',
            'Apply the approved change during the scheduled service window.',
            'Validate backup integrity and capture evidence for the service record.',
            'Inspect the workstation, replace faulty components if required, and test.',
            'Perform a remote health check and document recommendations.',
            'Configure access, confirm permissions, and obtain customer acceptance.',
            'Survey the site and prepare the final implementation notes.',
            'Investigate recurring alerts and confirm monitoring has returned to normal.',
        ];
    }
}
