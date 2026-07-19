<?php

namespace Tests\Feature\Cases;

use App\Domain\Cases\Actions\AddCaseActivity;
use App\Domain\Cases\Actions\ToggleCaseFollower;
use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Livewire\Cases\CaseWorkspace;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CaseActivityAndFollowerTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_and_internal_composers_persist_distinct_audiences(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create(['customer_visible' => true]);
        $action = app(AddCaseActivity::class);

        $reply = $action($engineer, $case, ActivityType::CustomerReply, 'We are investigating.');
        $note = $action($engineer, $case, ActivityType::InternalNote, 'Check switch port 12.', true);

        $this->assertSame(ActivityAudience::Customer, $reply->audience);
        $this->assertSame(ActivityAudience::Internal, $note->audience);
        $this->assertTrue($note->is_important);
    }

    public function test_staff_cannot_forge_system_activity_through_composer(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create();

        $this->expectException(DomainException::class);

        app(AddCaseActivity::class)($engineer, $case, ActivityType::System, 'Forged system message.');
    }

    public function test_case_conversation_renders_activities_in_chronological_order(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create(['customer_visible' => true]);

        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'created_by' => $engineer->getKey(),
            'type' => ActivityType::CustomerReply,
            'audience' => ActivityAudience::Customer,
            'body' => 'First customer update',
            'created_at' => now()->subHour(),
        ]);
        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'created_by' => $engineer->getKey(),
            'type' => ActivityType::InternalNote,
            'audience' => ActivityAudience::Internal,
            'body' => 'Later internal note',
            'created_at' => now(),
        ]);

        $this->actingAs($engineer);
        Livewire::test(CaseWorkspace::class, ['caseRecord' => $case])
            ->assertSee('Customer Conversation')
            ->assertSee('Internal Note · Staff Only')
            ->assertSeeInOrder(['First customer update', 'Later internal note']);
    }

    public function test_case_conversation_loads_large_activity_history_incrementally(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create();

        foreach (range(1, 55) as $number) {
            CaseActivity::query()->create([
                'case_id' => $case->getKey(),
                'created_by' => $engineer->getKey(),
                'type' => ActivityType::InternalNote,
                'audience' => ActivityAudience::Internal,
                'body' => sprintf('Timeline activity %02d', $number),
                'created_at' => now()->subMinutes(56 - $number),
            ]);
        }

        $this->actingAs($engineer);
        Livewire::test(CaseWorkspace::class, ['caseRecord' => $case])
            ->assertDontSee('Timeline activity 01')
            ->assertSee('Timeline activity 55')
            ->assertSee('View Earlier Activity (50 of 55)')
            ->call('loadEarlierActivity')
            ->assertSee('Timeline activity 01');
    }

    public function test_closed_case_rejects_new_activity_until_reopened(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->status(CaseStatus::Closed)->create();

        $this->expectException(DomainException::class);

        app(AddCaseActivity::class)($engineer, $case, ActivityType::InternalNote, 'Late note.');
    }

    public function test_follower_toggle_is_idempotent_in_each_direction(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create();
        $toggle = app(ToggleCaseFollower::class);

        $this->assertTrue($toggle($engineer, $case));
        $this->assertDatabaseHas('case_followers', ['case_id' => $case->id, 'user_id' => $engineer->id]);

        $this->assertFalse($toggle($engineer, $case));
        $this->assertDatabaseMissing('case_followers', ['case_id' => $case->id, 'user_id' => $engineer->id]);
    }
}
