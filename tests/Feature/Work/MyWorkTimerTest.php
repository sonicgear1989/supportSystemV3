<?php

namespace Tests\Feature\Work;

use App\Models\CaseRecord;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyWorkTimerTest extends TestCase
{
    use RefreshDatabase;

    public function test_running_timer_shows_its_local_start_time(): void
    {
        $user = User::factory()->create();
        $job = JobSheet::factory()->create(['engineer_id' => $user->getKey()]);

        TimeLog::query()->create([
            'job_sheet_id' => $job->getKey(),
            'user_id' => $user->getKey(),
            'running_user_id' => $user->getKey(),
            'started_at' => CarbonImmutable::parse('2026-07-18 07:23:00', 'UTC'),
            'created_by' => $user->getKey(),
            'updated_by' => $user->getKey(),
        ]);

        $this->actingAs($user)
            ->get(route('work.index'))
            ->assertOk()
            ->assertSee('Started 18 Jul, 15:23');
    }

    public function test_attention_queue_uses_the_real_total_and_links_to_the_full_view(): void
    {
        $user = User::factory()->create();
        CaseRecord::factory()->count(9)->create(['handler_id' => $user->getKey()]);

        $this->actingAs($user)
            ->get(route('work.index'))
            ->assertOk()
            ->assertSee('View All 9 Cases');
    }
}
