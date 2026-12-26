<?php

namespace App\Modules\Finance\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Finance\Enums\CashTransactionType;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\CompanyInvoiceRecord;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hasta borç hesabı: hizmet faturaları, parçalı tahsilat, ödeme dağıtımı
 * (payment_allocations) ve ters kayıtla iptal.
 *
 * Kurallar:
 * - Bakiye her zaman backend'de hesaplanır (frontend'den gelen bakiyeye güvenilmez).
 * - Tahsilat ve fatura kesimi AYRI süreçlerdir (GİB faturası takibi ayrı).
 * - Ödeme silinmez; iptal = durum + ters kayıt + dağıtımların geri alınması.
 */
class PatientAccountService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CashService $cash,
    ) {}

    /**
     * @param  array<int, array{service_id?: int|null, description: string, quantity?: int, unit_amount: float|string}>  $items
     */
    public function createInvoice(Patient $patient, array $items, ?string $notes, User $actor): PatientInvoice
    {
        $prepared = collect($items)->map(function (array $item): array {
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $unit = round((float) $item['unit_amount'], 2);

            return [
                'service_id' => $item['service_id'] ?? null,
                'description' => $item['description'],
                'quantity' => $quantity,
                'unit_amount' => $unit,
                'total' => round($quantity * $unit, 2),
            ];
        });

        $total = round($prepared->sum('total'), 2);

        if ($total <= 0) {
            throw ValidationException::withMessages(['items' => ['Fatura toplamı sıfırdan büyük olmalı.']]);
        }

        $creditApplied = 0.0;

        $invoice = DB::transaction(function () use ($patient, $prepared, $total, $notes, $actor, &$creditApplied): PatientInvoice {
            $invoice = PatientInvoice::query()->create([
                'patient_id' => $patient->id,
                'total_amount' => $total,
                'paid_amount' => 0,
                'status' => InvoiceStatus::Open,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $invoice->forceFill(['invoice_no' => sprintf('HINV-%06d', $invoice->id)])->save();

            foreach ($prepared as $item) {
                $invoice->items()->create($item);
            }

            // Hastanın önceki tahsilatlardan kalan avansı (alacağı) yeni faturaya otomatik mahsup edilir.
            $creditApplied = $this->applyCreditToInvoice($invoice, $patient);

            return $invoice;
        });

        $this->audit->record('finance.patient_invoice.create', $invoice, [
            'invoice_no' => $invoice->invoice_no,
            'total' => $total,
            'credit_applied' => $creditApplied,
        ], actor: $actor);

        return $invoice->fresh('items');
    }

    /**
     * Parçalı tahsilat: allocations verilmezse en eski açık faturalardan
     * otomatik dağıtılır. Toplam dağıtım = ödeme tutarı olmak zorundadır.
     *
     * @param  array<int, array{patient_invoice_id: int, amount: float|string}>  $allocations
     */
    public function pay(
        Patient $patient,
        string $amount,
        int $paymentMethodId,
        array $allocations,
        ?string $paidAt,
        ?string $notes,
        ?int $payingCompanyId,
        bool $invoiceIssued,
        ?string $invoiceNo,
        ?string $invoiceDate,
        User $actor,
    ): PatientPayment {
        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['Tutar sıfırdan büyük olmalı.']]);
        }

        $method = PaymentMethod::query()->findOrFail($paymentMethodId);
        $advanceAmount = 0.0;

        $payment = DB::transaction(function () use ($patient, $amount, $method, $allocations, $paidAt, $notes, $payingCompanyId, $invoiceIssued, $invoiceNo, $invoiceDate, $actor, &$advanceAmount): PatientPayment {
            /** @var Collection<int, PatientInvoice> $invoices */
            $invoices = PatientInvoice::query()
                ->where('patient_id', $patient->id)
                ->where('status', '<>', InvoiceStatus::Cancelled)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $planned = $this->planAllocations($invoices, $amount, $allocations);
            // Açık faturayı aşan kısım (veya açık fatura yoksa tüm tutar) avans/alacak olarak kalır.
            $advanceAmount = round($amount - array_sum(array_column($planned, 'amount')), 2);

            $payment = PatientPayment::query()->create([
                'patient_id' => $patient->id,
                'amount' => $amount,
                'payment_method_id' => $method->id,
                'paying_company_id' => $payingCompanyId,
                'cash_register_id' => $this->cash->currentRegister()->id,
                'paid_at' => $paidAt ? CarbonImmutable::parse($paidAt)->utc() : now(),
                'status' => PatientPayment::STATUS_COMPLETED,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $payment->forceFill(['payment_no' => sprintf('HPAY-%06d', $payment->id)])->save();

            foreach ($planned as $plan) {
                /** @var PatientInvoice $invoice */
                $invoice = $invoices->firstWhere('id', $plan['patient_invoice_id']);

                $payment->allocations()->create([
                    'patient_invoice_id' => $invoice->id,
                    'amount' => $plan['amount'],
                ]);

                $invoice->paid_amount = round((float) $invoice->paid_amount + $plan['amount'], 2);
                $invoice->status = InvoiceStatus::fromAmounts((string) $invoice->total_amount, (string) $invoice->paid_amount);
                $invoice->save();
            }

            if ($invoiceIssued && $payingCompanyId) {
                foreach ($planned as $plan) {
                    $invoice = $invoices->firstWhere('id', $plan['patient_invoice_id']);

                    if (! $invoice) {
                        continue;
                    }

                    CompanyInvoiceRecord::query()->updateOrCreate(
                        [
                            'invoiceable_type' => $invoice->getMorphClass(),
                            'invoiceable_id' => $invoice->id,
                            'company_id' => $payingCompanyId,
                        ],
                        [
                            'invoice_no' => $invoiceNo,
                            'invoice_date' => $invoiceDate ? CarbonImmutable::parse($invoiceDate)->toDateString() : now()->toDateString(),
                            'status' => $invoiceNo ? CompanyInvoiceRecord::STATUS_ISSUED : CompanyInvoiceRecord::STATUS_PENDING,
                            'created_by' => $actor->id,
                        ],
                    );
                }
            }

            $this->cash->record([
                'transaction_type' => CashTransactionType::PatientPayment,
                'direction' => 'in',
                'amount' => $amount,
                'payment_method_id' => $method->id,
                'related_company_id' => $payingCompanyId,
                'reference' => $payment,
                'description' => 'Tahsilat · '.$patient->full_name.' · '.$payment->payment_no,
                'occurred_at' => $payment->paid_at,
                'notes' => $notes,
            ], $actor);

            return $payment;
        });

        $this->audit->record('finance.patient_payment.create', $payment, [
            'payment_no' => $payment->payment_no,
            'amount' => $amount,
            'paying_company_id' => $payingCompanyId,
            'invoice_issued' => $invoiceIssued,
            'invoice_no' => $invoiceNo,
            'invoice_date' => $invoiceDate,
            'advance_amount' => $advanceAmount,
        ], actor: $actor);

        return $payment->fresh(['allocations.invoice']);
    }

    /**
     * Tahsilatı iptal et: dağıtımlar geri alınır, kasa ters kayıtla kapatılır,
     * kayıt silinmez.
     */
    public function cancelPayment(PatientPayment $payment, string $reason, User $actor): PatientPayment
    {
        if ($payment->status === PatientPayment::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['payment' => ['Bu tahsilat zaten iptal edilmiş.']]);
        }

        DB::transaction(function () use ($payment, $reason, $actor): void {
            $payment->load('allocations.invoice');

            foreach ($payment->allocations as $allocation) {
                $invoice = $allocation->invoice;

                if ($invoice && $invoice->status !== InvoiceStatus::Cancelled) {
                    $invoice->paid_amount = round(max(0, (float) $invoice->paid_amount - (float) $allocation->amount), 2);
                    $invoice->status = InvoiceStatus::fromAmounts((string) $invoice->total_amount, (string) $invoice->paid_amount);
                    $invoice->save();
                }
            }

            foreach ($payment->cashTransactions as $transaction) {
                $this->cash->reverse($transaction, $actor, 'Tahsilat iptali: '.$reason);
            }

            $payment->forceFill([
                'status' => PatientPayment::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => $reason,
            ])->save();
        });

        $this->audit->record('finance.patient_payment.cancel', $payment, ['reason' => $reason], actor: $actor);

        return $payment->fresh();
    }

    /**
     * Hastanın tamamlanmış tahsilatlarındaki dağıtılmamış (avans) tutardan
     * en eski ödemeden başlayarak yeni faturaya mahsup yazar.
     */
    private function applyCreditToInvoice(PatientInvoice $invoice, Patient $patient): float
    {
        $remaining = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);

        if ($remaining <= 0.001) {
            return 0.0;
        }

        $payments = PatientPayment::query()
            ->where('patient_id', $patient->id)
            ->where('status', PatientPayment::STATUS_COMPLETED)
            ->withSum('allocations as allocated_amount', 'amount')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $applied = 0.0;

        foreach ($payments as $payment) {
            if ($remaining <= 0.001) {
                break;
            }

            $advance = round((float) $payment->amount - (float) ($payment->allocated_amount ?? 0), 2);

            if ($advance <= 0.001) {
                continue;
            }

            $take = round(min($advance, $remaining), 2);

            $payment->allocations()->create([
                'patient_invoice_id' => $invoice->id,
                'amount' => $take,
            ]);

            $remaining = round($remaining - $take, 2);
            $applied = round($applied + $take, 2);
        }

        if ($applied > 0) {
            $invoice->paid_amount = round((float) $invoice->paid_amount + $applied, 2);
            $invoice->status = InvoiceStatus::fromAmounts((string) $invoice->total_amount, (string) $invoice->paid_amount);
            $invoice->save();
        }

        return $applied;
    }

    /**
     * @param  Collection<int, PatientInvoice>  $invoices
     * @param  array<int, array{patient_invoice_id: int, amount: float|string}>  $allocations
     * @return array<int, array{patient_invoice_id: int, amount: float}>
     */
    private function planAllocations($invoices, float $amount, array $allocations): array
    {
        if ($allocations !== []) {
            $planned = collect($allocations)->map(function (array $allocation) use ($invoices): array {
                $invoice = $invoices->firstWhere('id', (int) $allocation['patient_invoice_id']);

                if (! $invoice) {
                    throw ValidationException::withMessages([
                        'allocations' => ['Seçilen fatura bu hastaya ait değil veya iptal edilmiş.'],
                    ]);
                }

                if ($invoice->status === InvoiceStatus::Paid) {
                    throw ValidationException::withMessages(['allocations' => ['Seçilen fatura zaten ödenmiş.']]);
                }

                $allocationAmount = round((float) $allocation['amount'], 2);
                $remaining = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);

                if ($allocationAmount <= 0 || $allocationAmount > $remaining + 0.001) {
                    throw ValidationException::withMessages([
                        'allocations' => ["Fatura {$invoice->invoice_no} için kalan borcu aşan/geçersiz dağıtım."],
                    ]);
                }

                return ['patient_invoice_id' => $invoice->id, 'amount' => $allocationAmount];
            })->values()->all();

            $sum = round(array_sum(array_column($planned, 'amount')), 2);

            if (abs($sum - $amount) > 0.001) {
                throw ValidationException::withMessages([
                    'allocations' => ['Dağıtım toplamı ödeme tutarına eşit olmalı.'],
                ]);
            }

            return $planned;
        }

        // Otomatik dağıtım: en eski açık faturadan başlayarak. Açık fatura yoksa
        // veya fatura kalanlarını aşarsa artan kısım dağıtılmadan (avans) kalır.
        $remaining = $amount;
        $planned = [];

        foreach ($invoices as $invoice) {
            if ($remaining <= 0.001) {
                break;
            }

            $openAmount = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);

            if ($openAmount <= 0) {
                continue;
            }

            $take = round(min($openAmount, $remaining), 2);

            $planned[] = ['patient_invoice_id' => $invoice->id, 'amount' => $take];
            $remaining = round($remaining - $take, 2);
        }

        return $planned;
    }
}
