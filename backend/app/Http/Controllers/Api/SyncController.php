<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(
        private readonly SyncService $syncService,
    ) {}

    public function push(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mutations' => ['required', 'array', 'max:200'],
            'mutations.*.idempotency_key' => ['required', 'string', 'max:100'],
            'mutations.*.entity' => ['required', 'string', 'max:60'],
            'mutations.*.action' => ['required', 'string', 'in:create,update,delete'],
            'mutations.*.id' => ['required', 'string', 'max:64'],
            'mutations.*.updated_at' => ['nullable', 'date'],
            'mutations.*.data' => ['nullable', 'array'],
        ]);

        $response = $this->syncService->push($validated['mutations'], $request->user());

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
