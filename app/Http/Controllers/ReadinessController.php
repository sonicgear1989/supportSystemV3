<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ReadinessController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->database(),
            'private_storage' => $this->privateStorage(),
            'scheduler' => $this->freshHeartbeat('health:scheduler-heartbeat'),
            'queue' => $this->freshHeartbeat('health:queue-heartbeat'),
        ];
        $ready = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $ready ? 'ready' : 'not_ready',
            'checks' => $checks,
        ], $ready ? 200 : 503);
    }

    private function database(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function privateStorage(): bool
    {
        $path = 'health/'.Str::uuid().'.probe';

        try {
            $disk = Storage::disk((string) config('reporting.disk', 'local'));
            if (! $disk->put($path, 'ready') || ! $disk->exists($path)) {
                return false;
            }

            if (! $disk->delete($path)) {
                return false;
            }

            return ! Storage::disk((string) config('reporting.disk', 'local'))->exists($path);
        } catch (Throwable) {
            return false;
        }
    }

    private function freshHeartbeat(string $key): bool
    {
        try {
            $value = Cache::get($key);

            return is_string($value) && Carbon::parse($value)->greaterThanOrEqualTo(now()->subMinutes(3));
        } catch (Throwable) {
            return false;
        }
    }
}
