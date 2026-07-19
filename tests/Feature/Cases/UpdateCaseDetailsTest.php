<?php

namespace Tests\Feature\Cases;

use App\Domain\Cases\Actions\UpdateCaseDetails;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\Cases\Events\CaseAssigned;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class UpdateCaseDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_update_reassign_and_change_customer_visibility(): void
    {
        Event::fake([CaseAssigned::class]);

        $manager = User::factory()->manager()->create();
        $previousHandler = User::factory()->create();
        $newHandler = User::factory()->create();
        $customer = Customer::factory()->create(['phone' => '+60 7 555 0100']);
        $contact = Contact::factory()->for($customer)->create([
            'name' => 'Amina Hassan',
            'email' => 'amina@example.test',
            'phone' => '+60 12 345 6789',
        ]);
        $case = CaseRecord::factory()
            ->for($customer)
            ->for($previousHandler, 'handler')
            ->create(['customer_visible' => true]);
        $reportedAt = CarbonImmutable::parse('2026-07-18 09:30', 'Asia/Kuala_Lumpur')->utc();

        $updated = app(UpdateCaseDetails::class)(
            $manager,
            $case,
            $case->lock_version,
            $this->validInput($case, [
                'title' => 'Updated customer incident',
                'description' => 'Confirmed the revised impact and next action.',
                'document_number' => 'PO-2026-441',
                'priority' => Priority::Urgent->value,
                'reported_at' => $reportedAt,
                'handler_id' => $newHandler->getKey(),
                'contact_id' => $contact->getKey(),
                'customer_visible' => false,
            ]),
        );

        $this->assertSame('Updated customer incident', $updated->title);
        $this->assertSame('Confirmed the revised impact and next action.', $updated->description);
        $this->assertSame('PO-2026-441', $updated->document_number);
        $this->assertSame(Priority::Urgent, $updated->priority);
        $this->assertTrue($updated->reported_at->equalTo($reportedAt));
        $this->assertSame($newHandler->getKey(), $updated->handler_id);
        $this->assertSame($contact->getKey(), $updated->contact_id);
        $this->assertSame('Amina Hassan', $updated->contact_name);
        $this->assertSame('amina@example.test', $updated->email);
        $this->assertSame('+60 12 345 6789', $updated->phone);
        $this->assertFalse($updated->customer_visible);
        $this->assertSame(2, $updated->lock_version);
        $this->assertDatabaseHas('case_activities', [
            'case_id' => $case->getKey(),
            'body' => "Case reassigned to {$newHandler->name}.",
            'is_system' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.details_updated',
            'auditable_id' => $case->getKey(),
        ]);
        Event::assertDispatched(CaseAssigned::class, fn (CaseAssigned $event): bool => $event->case->is($updated) && $event->actor->is($manager));
    }

    public function test_engineer_cannot_reassign_their_case(): void
    {
        $engineer = User::factory()->create();
        $newHandler = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create(['customer_visible' => true]);

        try {
            app(UpdateCaseDetails::class)(
                $engineer,
                $case,
                $case->lock_version,
                $this->validInput($case, ['handler_id' => $newHandler->getKey()]),
            );
            $this->fail('An engineer must not be able to reassign their case.');
        } catch (AuthorizationException) {
            // Expected: only managers and admins can reassign cases.
        }

        $case->refresh();
        $this->assertSame($engineer->getKey(), $case->handler_id);
        $this->assertSame(1, $case->lock_version);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'case.details_updated',
            'auditable_id' => $case->getKey(),
        ]);
    }

    public function test_closed_case_details_are_blocked_until_the_case_is_reopened(): void
    {
        $manager = User::factory()->manager()->create();
        $handler = User::factory()->create();
        $case = CaseRecord::factory()
            ->for($handler, 'handler')
            ->status(CaseStatus::Closed)
            ->create(['customer_visible' => true]);

        try {
            app(UpdateCaseDetails::class)(
                $manager,
                $case,
                $case->lock_version,
                $this->validInput($case, ['title' => 'Must not be saved']),
            );
            $this->fail('Closed case details must remain locked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Reopen', $exception->getMessage());
        }

        $case->refresh();
        $this->assertNotSame('Must not be saved', $case->title);
        $this->assertSame(CaseStatus::Closed, $case->status);
        $this->assertSame(1, $case->lock_version);
    }

    public function test_locked_case_is_reauthorized_before_a_stale_engineer_update_is_applied(): void
    {
        $previousHandler = User::factory()->create();
        $newHandler = User::factory()->create();
        $case = CaseRecord::factory()->for($previousHandler, 'handler')->create(['customer_visible' => true]);

        CaseRecord::query()->whereKey($case->getKey())->update([
            'handler_id' => $newHandler->getKey(),
            'lock_version' => 2,
        ]);

        try {
            app(UpdateCaseDetails::class)(
                $previousHandler,
                $case,
                expectedVersion: 1,
                input: $this->validInput($case),
            );
            $this->fail('The previous handler must be denied after concurrent reassignment.');
        } catch (AuthorizationException) {
            // Expected: authorization is repeated against the locked, current row.
        }

        $case->refresh();
        $this->assertSame($newHandler->getKey(), $case->handler_id);
        $this->assertSame(2, $case->lock_version);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'case.details_updated',
            'auditable_id' => $case->getKey(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validInput(CaseRecord $case, array $overrides = []): array
    {
        return [
            'title' => $case->title,
            'description' => $case->description,
            'document_number' => $case->document_number,
            'priority' => $case->priority->value,
            'reported_at' => $case->reported_at,
            'handler_id' => $case->handler_id,
            'contact_id' => $case->contact_id,
            'customer_visible' => $case->customer_visible,
            ...$overrides,
        ];
    }
}
