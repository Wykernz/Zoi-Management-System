<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->string('search'));
        $perPage = min(max((int) $request->integer('per_page', 50), 1), 100);

        $likeOp = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $paginator = InventoryItem::query()
            ->when($search !== '', fn ($q) => $q->where('name', $likeOp, "%{$search}%"))
            ->orderBy('name')
            ->paginate($perPage);

        $paginator->through(fn (InventoryItem $item) => array_merge($item->toArray(), [
            'is_low_stock' => $item->isLowStock(),
        ]));

        return response()->json($paginator);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:40'],
            'current_stock' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $item = InventoryItem::create(array_merge([
            'reorder_level' => 0,
            'unit_cost' => 0,
        ], $data));

        return response()->json(array_merge($item->toArray(), ['is_low_stock' => $item->isLowStock()]), 201);
    }

    public function show(InventoryItem $inventoryItem): JsonResponse
    {
        return response()->json(array_merge($inventoryItem->toArray(), [
            'is_low_stock' => $inventoryItem->isLowStock(),
        ]));
    }

    public function update(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'unit' => ['sometimes', 'required', 'string', 'max:40'],
            'current_stock' => ['sometimes', 'required', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $inventoryItem->update($data);

        return response()->json(array_merge($inventoryItem->toArray(), [
            'is_low_stock' => $inventoryItem->isLowStock(),
        ]));
    }

    public function adjust(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        $data = $request->validate([
            'delta' => ['required', 'numeric'],
        ]);

        $newStock = max(0.0, round((float) $inventoryItem->current_stock + (float) $data['delta'], 3));
        $inventoryItem->update(['current_stock' => $newStock]);

        return response()->json(array_merge($inventoryItem->toArray(), [
            'is_low_stock' => $inventoryItem->isLowStock(),
        ]));
    }

    public function destroy(InventoryItem $inventoryItem): JsonResponse
    {
        $inventoryItem->delete();

        return response()->json(['message' => 'Inventory item deleted.', 'id' => $inventoryItem->id]);
    }
}
