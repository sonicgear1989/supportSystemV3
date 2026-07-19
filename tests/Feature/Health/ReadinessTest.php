<?php

namespace Tests\Feature\Health;

use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_ready_endpoint_requires_fresh_scheduler_and_queue_heartbeats(): void
    {
        Storage::fake('local');

        $this->getJson('/ready')
            ->assertServiceUnavailable()
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.private_storage', true)
            ->assertJsonPath('checks.scheduler', false)
            ->assertJsonPath('checks.queue', false);

        Cache::put('health:scheduler-heartbeat', now()->toIso8601String(), 600);
        Cache::put('health:queue-heartbeat', now()->toIso8601String(), 600);

        $this->getJson('/ready')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ready',
                'checks' => [
                    'database' => true,
                    'private_storage' => true,
                    'scheduler' => true,
                    'queue' => true,
                ],
            ]);
    }

    public function test_queue_heartbeat_records_worker_progress(): void
    {
        (new RecordQueueHeartbeat)->handle();

        $this->assertNotNull(Cache::get('health:queue-heartbeat'));
    }

    public function test_readiness_uses_configured_report_disk_and_never_exposes_exception_details(): void
    {
        config()->set('reporting.disk', 'reports-private');
        config()->set('filesystems.disks.reports-private', ['driver' => 'local', 'root' => null]);

        $this->getJson('/ready')
            ->assertServiceUnavailable()
            ->assertJsonPath('checks.private_storage', false)
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('message');

        Storage::fake('reports-private');
        Cache::put('health:scheduler-heartbeat', now()->toIso8601String(), 600);
        Cache::put('health:queue-heartbeat', now()->toIso8601String(), 600);

        $this->getJson('/ready')->assertOk();
    }

    public function test_readiness_endpoint_is_rate_limited_for_load_balancer_safety(): void
    {
        Storage::fake('local');
        Cache::put('health:scheduler-heartbeat', now()->toIso8601String(), 600);
        Cache::put('health:queue-heartbeat', now()->toIso8601String(), 600);

        $response = null;
        foreach (range(1, 61) as $request) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->getJson('/ready');
        }

        $response->assertTooManyRequests();
    }
}
