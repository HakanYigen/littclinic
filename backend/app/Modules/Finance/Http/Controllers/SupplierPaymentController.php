<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\SupplierPaymentStoreRequest;
use App\Modules\Finance\Models\SupplierInvoice;
use App\Modules\Finance\Models\SupplierPayment;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SupplierPaymentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ExpenseService $expenses) {}

    public function store(SupplierPaymentStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.expenses.manage');

        $invoice = SupplierInvoice::query()->findOrFail((int) $request->input('supplier_invoice_id'));

        $payment = $this->expenses->payInvoice(
            $invoice,
            (string) $request->input('amount'),
            (int) $request->input('payment_method_id'),
            $request->input('paying_company_id') ? (int) $request->input('paying_company_id') : null,
            $request->input('paid_at'),
            $request->input('notes'),
            $request->user(),
        );

        return response()->json(['data' => [
            'id' => $payment->id,
            'payment_no' => $payment->payment_no,
            'amount' => $payment->amount,
            'invoice_id' => $invoice->id,
            'invoice_remaining' => $invoice->fresh()->remainingAmount(),
        ]], 201);
    }

    public function cancel(Request $request, SupplierPayment $payment): JsonResponse
    {
        $this->authorize('finance.payments.cancel');

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $payment = $this->expenses->cancelPayment($payment, $data['reason'], $request->user());

        return response()->json(['data' => [
            'id' => $payment->id,
            'status' => $payment->status,
            'cancelled_at' => $payment->cancelled_at?->toIso8601String(),
        ]]);
    }
}
