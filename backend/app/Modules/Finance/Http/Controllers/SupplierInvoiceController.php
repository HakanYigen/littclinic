<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Http\Requests\SupplierInvoiceStoreRequest;
use App\Modules\Finance\Models\Supplier;
use App\Modules\Finance\Models\SupplierInvoice;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SupplierInvoiceController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('finance.expenses.view');

        $query = SupplierInvoice::query()
            ->with(['supplier:id,name', 'category:id,name', 'invoiceCompany:id,legal_name', 'payments:id,supplier_invoice_id,amount,status'])
            ->orderByDesc('id');

        if ($supplierId = $request->query('supplier_id')) {
            $query->where('supplier_id', (int) $supplierId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $invoices = $query->limit(200)->get()->map(fn (SupplierInvoice $invoice) => $this->payload($invoice));

        return response()->json(['data' => $invoices]);
    }

    public function store(SupplierInvoiceStoreRequest $request): JsonResponse
    {
        $this->authorize('finance.expenses.manage');

        $supplier = Supplier::query()->findOrFail((int) $request->input('supplier_id'));

        $invoice = $this->expenses->createInvoice(
            $supplier,
            $request->safe()->except('items'),
            $request->input('items'),
            $request->user(),
        );

        return response()->json(['data' => $this->payload($invoice->load(['supplier', 'category', 'invoiceCompany']))], 201);
    }

    public function show(Request $request, SupplierInvoice $invoice): JsonResponse
    {
        $this->authorize('finance.expenses.view');

        return response()->json([
            'data' => $this->payload($invoice->load(['supplier', 'category', 'invoiceCompany', 'items', 'payments.payingCompany'])),
            'items' => $invoice->items,
            'payments' => $invoice->payments,
        ]);
    }

    public function cancel(Request $request, SupplierInvoice $invoice): JsonResponse
    {
        $this->authorize('finance.expenses.manage');

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $invoice = $this->expenses->cancelInvoice($invoice, $data['reason'], $request->user());

        return response()->json(['data' => $this->payload($invoice->load('supplier'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SupplierInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'supplier' => ['id' => $invoice->supplier_id, 'name' => $invoice->supplier?->name],
            'category' => $invoice->category ? ['id' => $invoice->category->id, 'name' => $invoice->category->name] : null,
            'invoice_company' => $invoice->invoiceCompany ? ['id' => $invoice->invoiceCompany->id, 'name' => $invoice->invoiceCompany->legal_name] : null,
            'invoice_no' => $invoice->invoice_no,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'total_amount' => $invoice->total_amount,
            'paid_amount' => $invoice->paid_amount,
            'remaining_amount' => $invoice->remainingAmount(),
            'status' => ['value' => $invoice->status->value, 'label' => $invoice->status->label()],
            'description' => $invoice->description,
            'created_at' => $invoice->created_at?->toIso8601String(),
        ];
    }
}
