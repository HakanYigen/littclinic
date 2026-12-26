<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\SupplierInvoice;
use App\Modules\Finance\Models\SupplierPayment;
use Carbon\CarbonImmutable;

/**
 * Şirket bazlı gider raporları.
 * Gider = tedarikçi faturası (tahakkuk) · Ödeme = kasa/banka hareketi.
 * Aynı tutar iki kez gider sayılmaz.
 */
class FinanceReportService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function companyExpenses(array $filters): array
    {
        $invoiceQuery = SupplierInvoice::query()
            ->with(['supplier:id,name', 'invoiceCompany:id,legal_name', 'companyInvoiceRecords.company:id,legal_name'])
            ->where('status', '<>', 'cancelled');

        $paymentQuery = SupplierPayment::query()
            ->with(['supplier:id,name', 'payingCompany:id,legal_name', 'invoice.invoiceCompany:id,legal_name'])
            ->where('status', 'completed');

        if (! empty($filters['date_from'])) {
            $from = CarbonImmutable::parse($filters['date_from'])->startOfDay();
            $invoiceQuery->where('invoice_date', '>=', $from->toDateString());
            $paymentQuery->where('paid_at', '>=', $from->utc());
        }

        if (! empty($filters['date_to'])) {
            $to = CarbonImmutable::parse($filters['date_to'])->endOfDay();
            $invoiceQuery->where('invoice_date', '<=', $to->toDateString());
            $paymentQuery->where('paid_at', '<=', $to->utc());
        }

        if (! empty($filters['supplier_id'])) {
            $invoiceQuery->where('supplier_id', (int) $filters['supplier_id']);
            $paymentQuery->where('supplier_id', (int) $filters['supplier_id']);
        }

        if (! empty($filters['invoice_company_id'])) {
            $invoiceQuery->where('invoice_company_id', (int) $filters['invoice_company_id']);
        }

        if (! empty($filters['expense_category_id'])) {
            $invoiceQuery->where('expense_category_id', (int) $filters['expense_category_id']);
        }

        if (! empty($filters['paying_company_id'])) {
            $paymentQuery->where('paying_company_id', (int) $filters['paying_company_id']);
        }

        if (! empty($filters['payment_method_id'])) {
            $paymentQuery->where('payment_method_id', (int) $filters['payment_method_id']);
        }

        $invoices = $invoiceQuery->get();
        $payments = $paymentQuery->get();

        if (! empty($filters['invoice_status'])) {
            $invoices = $invoices->filter(fn (SupplierInvoice $invoice) => $this->invoiceStatus($invoice) === $filters['invoice_status']);
        }

        $invoiceTotal = round($invoices->sum(fn (SupplierInvoice $invoice) => (float) $invoice->total_amount), 2);
        $paidTotal = round($payments->sum(fn (SupplierPayment $payment) => (float) $payment->amount), 2);

        $byCompany = $invoices
            ->groupBy(fn (SupplierInvoice $invoice) => $invoice->invoiceCompany?->id ?? 0)
            ->map(fn ($group) => [
                'company_id' => $group->first()->invoiceCompany?->id,
                'company_name' => $group->first()->invoiceCompany?->legal_name ?? 'Şirket belirtilmemiş',
                'invoice_total' => number_format(round($group->sum(fn ($i) => (float) $i->total_amount), 2), 2, '.', ''),
            ])
            ->values()
            ->all();

        $byPayingCompany = $payments
            ->groupBy(fn (SupplierPayment $payment) => $payment->payingCompany?->id ?? 0)
            ->map(fn ($group) => [
                'company_id' => $group->first()->payingCompany?->id,
                'company_name' => $group->first()->payingCompany?->legal_name ?? 'Şirket belirtilmemiş',
                'paid_total' => number_format(round($group->sum(fn ($p) => (float) $p->amount), 2), 2, '.', ''),
            ])
            ->values()
            ->all();

        $byMethod = $payments
            ->groupBy('payment_method_id')
            ->map(fn ($group) => [
                'payment_method_id' => $group->first()->payment_method_id,
                'total' => number_format(round($group->sum(fn ($p) => (float) $p->amount), 2), 2, '.', ''),
            ])
            ->values()
            ->all();

        $bySupplier = $invoices
            ->groupBy('supplier_id')
            ->map(function ($group) use ($payments) {
                $supplierId = $group->first()->supplier_id;
                $supplierPayments = $payments->where('supplier_id', $supplierId);
                $total = round($group->sum(fn ($i) => (float) $i->total_amount), 2);
                $paid = round($supplierPayments->sum(fn ($p) => (float) $p->amount), 2);

                return [
                    'supplier_id' => $supplierId,
                    'supplier_name' => $group->first()->supplier?->name,
                    'invoice_total' => number_format($total, 2, '.', ''),
                    'paid_total' => number_format($paid, 2, '.', ''),
                    'remaining' => number_format(max(0, $total - $paid), 2, '.', ''),
                ];
            })
            ->values()
            ->all();

        $statusCounts = ['issued' => 0, 'pending' => 0, 'none' => 0];
        foreach ($invoices as $invoice) {
            $statusCounts[$this->invoiceStatus($invoice)]++;
        }

        $payerDifferent = $payments
            ->filter(function (SupplierPayment $payment) {
                $invoiceCompany = $payment->invoice?->invoiceCompany?->id;

                return $invoiceCompany !== null
                    && $payment->paying_company_id !== null
                    && $invoiceCompany !== $payment->paying_company_id;
            })
            ->map(fn (SupplierPayment $payment) => [
                'payment_id' => $payment->id,
                'payment_no' => $payment->payment_no,
                'supplier' => $payment->supplier?->name,
                'paying_company' => $payment->payingCompany?->legal_name,
                'invoice_company' => $payment->invoice?->invoiceCompany?->legal_name,
                'amount' => $payment->amount,
            ])
            ->values()
            ->all();

        return [
            'filters' => $filters,
            'totals' => [
                'invoice_total' => number_format($invoiceTotal, 2, '.', ''),
                'paid_total' => number_format($paidTotal, 2, '.', ''),
                'remaining_total' => number_format(max(0, $invoiceTotal - $paidTotal), 2, '.', ''),
                'invoice_count' => $invoices->count(),
                'payment_count' => $payments->count(),
            ],
            'by_invoice_company' => $byCompany,
            'by_paying_company' => $byPayingCompany,
            'by_payment_method' => $byMethod,
            'by_supplier' => $bySupplier,
            'invoice_status_counts' => $statusCounts,
            'payer_differs_from_invoice_company' => $payerDifferent,
        ];
    }

    private function invoiceStatus(SupplierInvoice $invoice): string
    {
        $record = $invoice->companyInvoiceRecords->first();

        if (! $record) {
            return 'none';
        }

        return $record->status === 'issued' ? 'issued' : 'pending';
    }
}
