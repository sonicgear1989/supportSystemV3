<?php

namespace Tests\Feature\Notifications;

use App\Domain\JobSheets\Events\JobAcceptanceRequested;
use App\Listeners\NotifyAcceptanceReviewers;
use App\Models\JobSheet;
use App\Models\User;
use App\Notifications\JobAcceptanceRequestedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkflowNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_acceptance_reviewers_are_notified_after_a_request(): void
    {
        Notification::fake();
        $actor = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $job = JobSheet::factory()->create(['engineer_id' => $actor->getKey()]);

        app(NotifyAcceptanceReviewers::class)->handle(new JobAcceptanceRequested($job, $actor));

        Notification::assertSentTo($manager, JobAcceptanceRequestedNotification::class);
        Notification::assertNotSentTo($actor, JobAcceptanceRequestedNotification::class);
    }

    public function test_an_absolute_notification_url_falls_back_to_my_work(): void
    {
        $user = User::factory()->create();
        $notificationId = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => JobAcceptanceRequestedNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->getKey(),
            'data' => json_encode([
                'title' => 'Unsafe redirect test',
                'url' => 'https://evil.example/collect',
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('notifications.read', $notificationId))
            ->assertRedirect(route('work.index'));

        $this->assertDatabaseMissing('notifications', [
            'id' => $notificationId,
            'read_at' => null,
        ]);
    }
}
