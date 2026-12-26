<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\PatientPaymentStoreRequest;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Finance\Services\PatientAccountService;
use App\Modules\Patients\Models\Patient;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class PatientPaymentController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PatientAccountService $accounts) {}

    /**
     * Parçalı tahsilat (Idempotency-Key destekli route).
     */
    public function store(PatientPaymentStoreRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('finance.payments.create');

        if ($request->boolean('invoice_issued') && ! $request->input('paying_company_id')) {
            throw ValidationException::withMessages([
                'paying_company_id' => ['Fatura kesildiğinde şirket seçilmelidir.'],
            ]);
        }

        $payment = $this->accounts->pay(
            $patient,
            (string) $request->input('amount'),
            (int) $request->input('payment_method_id'),
            $request->input('allocations', []),
            $request->input('paid_at'),
            $request->input('notes'),
            $request->input('paying_company_id') ? (int) $request->input('paying_company_id') : null,
            $request->boolean('invoice_issued'),
            $request->input('invoice_no'),
            $request->input('invoice_date'),
            $request->user(),
        );

        $payment->load(['allocations.invoice:id,invoice_no,status,total_amount,paid_amount', 'paymentMethod:id,name', 'payingCompany:id,legal_name']);
        $payment->setAttribute('advance_amount', number_format($payment->advanceAmount(), 2, '.', ''));

        return response()->json(['data' => $payment], 201);
    }

    public function cancel(Request $request, PatientPayment $payment): JsonResponse
    {
        $this->authorize('finance.payments.cancel');

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $payment = $this->accounts->cancelPayment($payment, $data['reason'], $request->user());

        return response()->json([
            'data' => $payment->load(['allocations.invoice:id,invoice_no,status,total_amount,paid_amount']),
        ]);
    }
}
