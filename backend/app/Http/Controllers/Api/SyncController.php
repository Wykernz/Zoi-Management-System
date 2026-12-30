<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SyncPushRequest;
use App\Services\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SyncController extends Controller
{
    public function __construct(
        private readonly SyncService $syncService,
    ) {}

    public function push(SyncPushRequest $request): JsonResponse
    {
        $requestId = (string) ($request->attributes->get('request_id') ?: $request->header('X-Request-Id') ?: Str::uuid());
        $startedAt = microtime(true);

        $response = $this->syncService->push($request->validated('mutations'), $request->user());
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        $rejectedCount = 0;
        foreach ($response['results'] as $item) {
            if (($item['status'] ?? '') === 'rejected') {
                $rejectedCount++;
            }
        }

        $context = [
            'request_id' => $requestId,
            'user_id' => $request->user()?->id,
            'mutations_count' => count($response['results']),
            'rejected_count' => $rejectedCount,
            'duration_ms' => $durationMs,
        ];

        if ($rejectedCount > 0) {
            Log::warning('sync.push.partial_failure', $context);
        } else {
            Log::info('sync.push.ok', $context);
        }

        return response()
            ->json($response)
            ->header('X-Request-Id', $requestId)
            ->header('Cache-Control', 'private, no-store');
    }

    public function pull(Request $request): JsonResponse
    {
        $requestId = (string) ($request->attributes->get('request_id') ?: $request->header('X-Request-Id') ?: Str::uuid());
        $startedAt = microtime(true);

        $validated = $request->validate([
            'since' => ['nullable', 'date'],
            'updated_since' => ['nullable', 'date'],
        ]);

        $since = $validated['since'] ?? $validated['updated_since'] ?? null;
        $response = $this->syncService->pull($since);
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        Log::info('sync.pull.ok', [
            'request_id' => $requestId,
            'user_id' => $request->user()?->id,
            'since' => $since,
            'duration_ms' => $durationMs,
        ]);

        return response()
            ->json($response)
            ->header('X-Request-Id', $requestId)
            ->header('Cache-Control', 'private, no-store');
    }
}
