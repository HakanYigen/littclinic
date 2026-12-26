<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\ExpenseStoreRequest;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

class ExpenseController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ExpenseService $expenses) {}

    /**
     * Kasa > Yeni Gider: tedarikçi faturası + ödeme + kasa hareketi tek
     * transaction'da. Idempotency-Key route middleware ile korunur.
     */
    public function store(ExpenseStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.expenses.manage');

        $data = $request->validated();

        $invoice = $this->expenses->createExpense($data, $request->user());

        // Fatura dosyası private storage'da saklanır.
        if ($request->hasFile('invoice_file')) {
            $path = $request->file('invoice_file')->store('finance/supplier-invoices', 'local');
            $invoice->forceFill(['file_path' => $path])->save();
        }

        return response()->json(['data' => [
            'id' => $invoice->id,
            'supplier_id' => $invoice->supplier_id,
            'total_amount' => $invoice->total_amount,
            'paid_amount' => $invoice->paid_amount,
            'status' => $invoice->status->value,
            'has_file' => $invoice->file_path !== null,
        ]], 201);
    }
}
