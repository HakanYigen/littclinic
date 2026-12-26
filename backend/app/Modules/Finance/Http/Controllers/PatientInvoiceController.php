<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\PatientInvoiceStoreRequest;
use App\Modules\Finance\Models\CompanyInvoiceRecord;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Finance\Services\PatientAccountService;
use App\Modules\Patients\Models\Patient;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PatientInvoiceController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PatientAccountService $accounts) {}

    /**
     * Hasta hesabı: faturalar, ödemeler ve kalan bakiye (backend hesabı).
     */
    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorize('finance.payments.view');

        $invoices = PatientInvoice::query()
            ->with(['items', 'companyInvoiceRecords.company:id,legal_name'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('id')
            ->get();

        $payments = PatientPayment::query()
            ->with(['allocations.invoice:id,invoice_no', 'paymentMethod:id,name,code'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $payments->each(function (PatientPayment $payment): void {
            $payment->setAttribute('advance_amount', number_format($payment->advanceAmount(), 2, '.', ''));
        });

        $balance = $invoices
            ->where('status', '<>', 'cancelled')
            ->sum(fn (PatientInvoice $invoice) => (float) $invoice->total_amount - (float) $invoice->paid_amount);

        // Hasta avansı/alacağı: tamamlanmış tahsilatların faturaya dağıtılmamış kısmı.
        $credit = PatientPayment::query()
            ->where('patient_id', $patient->id)
            ->where('status', PatientPayment::STATUS_COMPLETED)
            ->withSum('allocations as allocated_amount', 'amount')
            ->get(['id', 'amount'])
            ->sum(fn (PatientPayment $payment) => max(0, (float) $payment->amount - (float) ($payment->allocated_amount ?? 0)));

        return response()->json([
            'data' => [
                'invoices' => $invoices,
                'payments' => $payments,
                'balance' => number_format(max(0, $balance), 2, '.', ''),
                'credit' => number_format(max(0, $credit), 2, '.', ''),
            ],
        ]);
    }

    /**
     * Faturalı hastalar raporu: hasta faturalarına bağlı şirket fatura kayıtları.
     */
    public function invoiced(Request $request): JsonResponse
    {
        $this->authorize('finance.payments.view');

        $query = CompanyInvoiceRecord::query()
            ->where('invoiceable_type', PatientInvoice::class)
            ->with(['invoiceable.patient:id,first_name,last_name,patient_no', 'company:id,legal_name'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id');

        if ($companyId = $request->query('company_id')) {
            $query->where('company_id', (int) $companyId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', (string) $status);
        }

        $records = $query->limit(500)->get()->map(function (CompanyInvoiceRecord $record): array {
            $invoice = $record->invoiceable;

            return [
                'id' => $record->id,
                'invoice_id' => $invoice?->id,
                'invoice_no' => $record->invoice_no ?? $invoice?->invoice_no,
                'invoice_date' => $record->invoice_date?->toDateString(),
                'status' => $record->status,
                'patient' => $invoice?->patient ? [
                    'id' => $invoice->patient->id,
                    'full_name' => $invoice->patient->full_name,
                    'patient_no' => $invoice->patient->patient_no,
                ] : null,
                'company' => $record->company ? [
                    'id' => $record->company->id,
                    'legal_name' => $record->company->legal_name,
                ] : null,
                'total_amount' => $invoice?->total_amount,
                'paid_amount' => $invoice?->paid_amount,
            ];
        });

        return response()->json(['data' => $records]);
    }

    public function store(PatientInvoiceStoreRequest $request, Patient $patient): JsonResponse
    {
        $this->authorize('finance.payments.create');

        $invoice = $this->accounts->createInvoice(
            $patient,
            $request->input('items'),
            $request->input('notes'),
            $request->user(),
        );

        return response()->json(['data' => $invoice], 201);
    }
}
