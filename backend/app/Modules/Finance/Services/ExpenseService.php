<?php

namespace App\Modules\Finance\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Finance\Enums\CashTransactionType;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\CompanyInvoiceRecord;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Finance\Models\Supplier;
use App\Modules\Finance\Models\SupplierInvoice;
use App\Modules\Finance\Models\SupplierPayment;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gider, tedarikçi faturası/ödemesi ve şirket bazlı muhasebe.
 *
 * Üç kavram AYRI tutulur:
 * 1. Ödemeyi yapan şirket  → supplier_payments.paying_company_id
 * 2. Ödeme yapılan tedarikçi → supplier_id
 * 3. Faturanın düzenlendiği şirket → supplier_invoices.invoice_company_id
 *
 * Gider raporu faturalardan (tahakkuk), kasa hareketi ödemelerden sayılır →
 * aynı tutar iki kez gider sayılmaz.
 */
class ExpenseService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CashService $cash,
    ) {}

    /**
     * Kasa > Yeni Gider formu: tedarikçi faturası + ödemesi + kasa hareketi
     * tek transaction'da oluşturulur.
     *
     * @param  array<string, mixed>  $data
     */
    public function createExpense(array $data, User $actor): SupplierInvoice
    {
        $invoice = DB::transaction(function () use ($data, $actor): SupplierInvoice {
            $invoice = SupplierInvoice::query()->create([
                'supplier_id' => $data['supplier_id'],
                'expense_category_id' => $data['expense_category_id'] ?? null,
                'invoice_no' => $data['invoice_no'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'total_amount' => round((float) $data['amount'], 2),
                'paid_amount' => 0,
                'status' => InvoiceStatus::Open,
                'description' => $data['description'],
                'invoice_company_id' => $data['invoice_company_id'] ?? null,
                'created_by' => $actor->id,
            ]);

            $invoice->items()->create([
                'description' => $data['description'],
                'quantity' => 1,
                'unit_amount' => round((float) $data['amount'], 2),
                'total' => round((float) $data['amount'], 2),
            ]);

            $this->payInvoice(
                $invoice,
                (string) $data['amount'],
                (int) $data['payment_method_id'],
                isset($data['paying_company_id']) ? (int) $data['paying_company_id'] : null,
                $data['paid_at'] ?? now()->toIso8601String(),
                $data['notes'] ?? null,
                $actor,
                withinTransaction: true,
            );

            // Fatura şirketi/adına düzenlenme bilgisi ayrı izlenir (e-Fatura yok).
            if (! empty($data['invoice_company_id'])) {
                CompanyInvoiceRecord::query()->create([
                    'invoiceable_type' => $invoice->getMorphClass(),
                    'invoiceable_id' => $invoice->id,
                    'company_id' => $data['invoice_company_id'],
                    'invoice_no' => $data['invoice_no'] ?? null,
                    'invoice_date' => $data['invoice_date'],
                    'status' => ! empty($data['invoice_no'])
                        ? CompanyInvoiceRecord::STATUS_ISSUED
                        : ($data['invoice_issued'] ?? false ? CompanyInvoiceRecord::STATUS_PENDING : CompanyInvoiceRecord::STATUS_NONE),
                    'notes' => $data['invoice_notes'] ?? null,
                    'created_by' => $actor->id,
                ]);
            }

            return $invoice;
        });

        $this->audit->record('finance.expense.create', $invoice, [
            'total' => $invoice->total_amount,
            'supplier_id' => $invoice->supplier_id,
            'paying_company_id' => $data['paying_company_id'] ?? null,
            'invoice_company_id' => $data['invoice_company_id'] ?? null,
        ], actor: $actor);

        return $invoice->fresh();
    }

    /**
     * Tedarikçi faturası (borç kaydı) oluşturma.
     *
     * @param  array<int, array{description: string, quantity?: int, unit_amount: float|string}>  $items
     */
    public function createInvoice(Supplier $supplier, array $data, array $items, User $actor): SupplierInvoice
    {
        $invoice = DB::transaction(function () use ($supplier, $data, $items, $actor): SupplierInvoice {
            $invoice = SupplierInvoice::query()->create([
                'supplier_id' => $supplier->id,
                'expense_category_id' => $data['expense_category_id'] ?? null,
                'invoice_no' => $data['invoice_no'] ?? null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'total_amount' => 0,
                'paid_amount' => 0,
                'status' => InvoiceStatus::Open,
                'description' => $data['description'] ?? null,
                'invoice_company_id' => $data['invoice_company_id'] ?? null,
                'created_by' => $actor->id,
            ]);

            $total = 0.0;

            foreach ($items as $item) {
                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                $unit = round((float) $item['unit_amount'], 2);
                $lineTotal = round($quantity * $unit, 2);
                $total += $lineTotal;

                $invoice->items()->create([
                    'description' => $item['description'],
                    'quantity' => $quantity,
                    'unit_amount' => $unit,
                    'total' => $lineTotal,
                ]);
            }

            $invoice->forceFill(['total_amount' => round($total, 2)])->save();

            return $invoice;
        });

        $this->audit->record('finance.supplier_invoice.create', $invoice, ['total' => $invoice->total_amount], actor: $actor);

        return $invoice->fresh('items');
    }

    /**
     * Tedarikçi faturasına kısmi/tam ödeme. Kalan borcu aşan ödeme reddedilir.
     */
    public function payInvoice(
        SupplierInvoice $invoice,
        string $amount,
        int $paymentMethodId,
        ?int $payingCompanyId,
        ?string $paidAt,
        ?string $notes,
        User $actor,
        bool $withinTransaction = false,
    ): SupplierPayment {
        $run = function () use ($invoice, $amount, $paymentMethodId, $payingCompanyId, $paidAt, $notes, $actor): SupplierPayment {
            /** @var SupplierInvoice $locked */
            $locked = SupplierInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === InvoiceStatus::Cancelled) {
                throw ValidationException::withMessages(['invoice' => ['İptal edilmiş faturaya ödeme yapılamaz.']]);
            }

            $amount = round((float) $amount, 2);
            $remaining = round((float) $locked->total_amount - (float) $locked->paid_amount, 2);

            if ($amount <= 0 || $amount > $remaining + 0.001) {
                throw ValidationException::withMessages(['amount' => ['Ödeme tutarı kalan borçtan büyük veya geçersiz.']]);
            }

            $method = PaymentMethod::query()->findOrFail($paymentMethodId);

            $payment = SupplierPayment::query()->create([
                'supplier_id' => $locked->supplier_id,
                'supplier_invoice_id' => $locked->id,
                'amount' => $amount,
                'payment_method_id' => $method->id,
                'paying_company_id' => $payingCompanyId,
                'paid_at' => $paidAt ? CarbonImmutable::parse($paidAt)->utc() : now(),
                'status' => SupplierPayment::STATUS_COMPLETED,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $payment->forceFill(['payment_no' => sprintf('SPAY-%06d', $payment->id)])->save();

            $locked->paid_amount = round((float) $locked->paid_amount + $amount, 2);
            $locked->status = InvoiceStatus::fromAmounts((string) $locked->total_amount, (string) $locked->paid_amount);
            $locked->save();

            $this->cash->record([
                'transaction_type' => CashTransactionType::SupplierPayment,
                'direction' => 'out',
                'amount' => $amount,
                'payment_method_id' => $method->id,
                'reference' => $payment,
                'related_company_id' => $payingCompanyId,
                'description' => 'Tedarikçi ödemesi · '.$locked->supplier?->name.' · '.($locked->invoice_no ?? '#'.$locked->id),
                'occurred_at' => $payment->paid_at,
                'notes' => $notes,
            ], $actor);

            return $payment;
        };

        $payment = $withinTransaction ? $run() : DB::transaction($run);

        $this->audit->record('finance.supplier_payment.create', $payment, [
            'invoice_id' => $invoice->id,
            'amount' => $payment->amount,
            'paying_company_id' => $payingCompanyId,
        ], actor: $actor);

        return $payment;
    }

    /**
     * Ödeme iptali: fatura bakiyesi geri alınır, kasa ters kayıtla kapatılır.
     */
    public function cancelPayment(SupplierPayment $payment, string $reason, User $actor): SupplierPayment
    {
        if ($payment->status === SupplierPayment::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['payment' => ['Bu ödeme zaten iptal edilmiş.']]);
        }

        DB::transaction(function () use ($payment, $reason, $actor): void {
            $invoice = $payment->invoice;

            if ($invoice && $invoice->status !== InvoiceStatus::Cancelled) {
                $invoice->paid_amount = round(max(0, (float) $invoice->paid_amount - (float) $payment->amount), 2);
                $invoice->status = InvoiceStatus::fromAmounts((string) $invoice->total_amount, (string) $invoice->paid_amount);
                $invoice->save();
            }

            foreach ($payment->cashTransactions as $transaction) {
                $this->cash->reverse($transaction, $actor, 'Tedarikçi ödemesi iptali: '.$reason);
            }

            $payment->forceFill([
                'status' => SupplierPayment::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();
        });

        $this->audit->record('finance.supplier_payment.cancel', $payment, ['reason' => $reason], actor: $actor);

        return $payment->fresh();
    }

    public function cancelInvoice(SupplierInvoice $invoice, string $reason, User $actor): SupplierInvoice
    {
        if ((float) $invoice->paid_amount > 0) {
            throw ValidationException::withMessages([
                'invoice' => ['Ödemesi olan fatura iptal edilemez; önce ödemeleri ters kayıtla iptal edin.'],
            ]);
        }

        $invoice->forceFill([
            'status' => InvoiceStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ])->save();

        $this->audit->record('finance.supplier_invoice.cancel', $invoice, ['reason' => $reason], actor: $actor);

        return $invoice->fresh();
    }
}
