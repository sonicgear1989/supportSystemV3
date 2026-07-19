<?php

namespace Tests\Feature\Cases;

use App\Domain\Cases\Actions\TransitionCaseStatus;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Exceptions\InvalidCaseTransition;
use App\Domain\Cases\Exceptions\StaleCaseVersion;
use App\Livewire\Cases\CaseWorkspace;
use App\Models\CaseRecord;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CaseTransitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_transition_increments_version_and_records_history(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->status(CaseStatus::Acknowledged)->create();

        $changed = app(TransitionCaseStatus::class)(
            $engineer,
            $case,
            CaseStatus::InProgress,
            expectedVersion: 1,
        );

        $this->assertSame(CaseStatus::InProgress, $changed->status);
        $this->assertSame(2, $changed->lock_version);
        $this->assertDatabaseHas('case_transitions', [
            'case_id' => $case->id,
            'from_status' => 'AK',
            'to_status' => 'IP',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'case.status_changed',
            'auditable_id' => $case->id,
        ]);
    }

    public function test_open_case_cannot_skip_directly_to_complete(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->status(CaseStatus::Open)->create();

        $this->expectException(InvalidCaseTransition::class);

        app(TransitionCaseStatus::class)($engineer, $case, CaseStatus::Complete, 1);
    }

    public function test_hold_and_close_transitions_require_a_reason(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->status(CaseStatus::InProgress)->create();

        $this->expectException(InvalidCaseTransition::class);

        app(TransitionCaseStatus::class)($engineer, $case, CaseStatus::OnHold, 1);
    }

    public function test_closed_at_is_explicit_and_is_cleared_when_reopened(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->status(CaseStatus::Complete)->create();
        $closed = app(TransitionCaseStatus::class)($engineer, $case, CaseStatus::Closed, 1, 'Work accepted internally.');

        $this->assertNotNull($closed->closed_at);

        $reopened = app(TransitionCaseStatus::class)($engineer, $closed, CaseStatus::InProgress, 2, 'Customer reported a recurrence.');

        $this->assertNull($reopened->closed_at);
        $this->assertSame(CaseStatus::InProgress, $reopened->status);
    }

    public function test_stale_expected_version_prevents_overwriting_newer_work(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create(['lock_version' => 4]);

        $this->expectException(StaleCaseVersion::class);

        app(TransitionCaseStatus::class)($engineer, $case, CaseStatus::InProgress, expectedVersion: 3);
    }

    public function test_engineer_cannot_transition_a_case_owned_by_someone_else(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $case = CaseRecord::factory()->for($owner, 'handler')->create();

        $this->expectException(AuthorizationException::class);

        app(TransitionCaseStatus::class)($other, $case, CaseStatus::InProgress, 1);
    }

    public function test_selecting_a_valid_status_enables_the_review_control(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()
            ->for($engineer, 'handler')
            ->status(CaseStatus::Acknowledged)
            ->create();

        $this->actingAs($engineer);
        $component = Livewire::test(CaseWorkspace::class, ['caseRecord' => $case])
            ->set('targetStatus', CaseStatus::InProgress->value)
            ->assertSet('targetStatus', CaseStatus::InProgress->value)
            ->assertSeeHtml('id="target-status"');

        preg_match('/<button[^>]*wire:click="reviewTransition"[^>]*>/', $component->html(), $matches);
        $this->assertNotEmpty($matches);
        $this->assertDoesNotMatchRegularExpression('/\sdisabled(?:\s|=|>)/', $matches[0]);
    }
}
