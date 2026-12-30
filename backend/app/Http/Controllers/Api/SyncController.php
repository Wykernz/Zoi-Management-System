<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SyncPushRequest;
use App\Services\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(
        private readonly SyncService $syncService,
    ) {}

    public function push(SyncPushRequest $request): JsonResponse
    {
        $response = $this->syncService->push($request->validated('mutations'), $request->user());

        return response()->json($response);
    }

    public function pull(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'since' => ['nullable', 'date'],
        ]);

        $response = $this->syncService->pull($validated['since'] ?? null);

        return response()->json($response);
    }
}
