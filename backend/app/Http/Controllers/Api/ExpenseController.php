<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $category = (string) $request->string('category');
        $dateFrom = (string) $request->string('date_from');
        $dateTo = (string) $request->string('date_to');

        $expenses = Expense::query()
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('expense_date', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('expense_date', '<=', $dateTo))
            ->latest('expense_date')
            ->paginate(30);

        return response()->json($expenses);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'receipt_url' => ['nullable', 'url:http,https', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $expense = Expense::create(array_merge($data, [
            'payment_method' => $data['payment_method'] ?? 'cash',
            'created_by' => $request->user()->id,
        ]));

        return response()->json($expense, 201);
    }

    public function show(Expense $expense): JsonResponse
    {
        return response()->json($expense);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        $data = $request->validate([
            'category' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['sometimes', 'required', 'string', 'max:200'],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'expense_date' => ['sometimes', 'required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'receipt_url' => ['nullable', 'url:http,https', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $expense->update($data);

        return response()->json($expense);
    }

    public function destroy(Expense $expense): JsonResponse
    {
        $expense->delete();

        return response()->json(['message' => 'Expense deleted.', 'id' => $expense->id]);
    }
}
