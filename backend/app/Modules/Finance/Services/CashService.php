<?php

namespace App\Modules\Finance\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Finance\Enums\CashTransactionType;
use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\CashRegister;
use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Finance\Models\SupplierPayment;
use App\Modules\Users\Models\Company;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kasa: hareketler, günlük özet, gün sonu kapanışı/onayı/düzeltmesi ve
 * şirketler arası transfer. Kayıtlar append-only'dir; iptal = ters kayıt.
 */
class CashService
{
    public function __construct(private readonly AuditService $audit) {}

    public function currentRegister(): CashRegister
    {
        return CashRegister::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    /**
     * @param  array<int, mixed>  $data
     */
    public function record(array $data, User $actor): CashTransaction
    {
        $method = isset($data['payment_method_id'])
            ? PaymentMethod::query()->find($data['payment_method_id'])
            : null;

        $reference = $data['reference'] ?? null;

        return CashTransaction::query()->create([
            'cash_register_id' => $data['cash_register_id'] ?? $this->currentRegister()->id,
            'transaction_type' => $data['transaction_type'],
            'direction' => $data['direction'],
            'amount' => round((float) $data['amount'], 2),
            'payment_method_id' => $method?->id,
            'affects_physical_cash' => $method?->affects_physical_cash ?? (bool) ($data['affects_physical_cash'] ?? false),
            'reference_type' => $reference instanceof Model ? $reference->getMorphClass() : null,
            'reference_id' => $reference instanceof Model ? $reference->getKey() : null,
            'related_company_id' => $data['related_company_id'] ?? null,
            'description' => $data['description'],
            'actor_id' => $actor->id,
            'actor_display_name' => $actor->name,
            'actor_display_color' => $actor->display_color,
            'occurred_at' => $data['occurred_at'] ?? now(),
            'transfer_group' => $data['transfer_group'] ?? null,
            'cash_closing_id' => $data['cash_closing_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /**
     * Personel tarafından girilen manuel kasa giriş/çıkış kaydı.
     * Hasta/tedarikçi/fatura bağlantısı kurmaz; kasa bilgisi döndürmez.
     */
    public function recordEntry(string $direction, string $amount, int $paymentMethodId, int $companyId, string $description, ?string $notes, User $actor): CashTransaction
    {
        $type = $direction === 'in' ? CashTransactionType::CashIn : CashTransactionType::CashOut;
        $company = Company::query()->findOrFail($companyId);

        $transaction = $this->record([
            'transaction_type' => $type,
            'direction' => $direction,
            'amount' => $amount,
            'payment_method_id' => $paymentMethodId,
            'related_company_id' => $company->id,
            'description' => $description,
            'notes' => $notes,
            'occurred_at' => now(),
        ], $actor);

        $this->audit->record('finance.cash.entry.create', $transaction, [
            'direction' => $direction,
            'amount' => $amount,
            'payment_method_id' => $paymentMethodId,
            'company_id' => $company->id,
            'company' => $company->legal_name,
            'description' => $description,
        ], actor: $actor);

        return $transaction;
    }

    /**
     * Ters kayıt: orijinal kayıt ASLA değiştirilmez/silinmez.
     */
    public function reverse(CashTransaction $transaction, User $actor, string $reason): CashTransaction
    {
        $alreadyReversed = CashTransaction::query()->where('reversal_of_id', $transaction->id)->exists();

        if ($alreadyReversed) {
            throw ValidationException::withMessages(['transaction' => ['Bu işlem zaten ters kayıtla kapatılmış.']]);
        }

        return DB::transaction(function () use ($transaction, $actor, $reason): CashTransaction {
            $reversal = $this->record([
                'cash_register_id' => $transaction->cash_register_id,
                'transaction_type' => CashTransactionType::Correction,
                'direction' => $transaction->direction === 'in' ? 'out' : 'in',
                'amount' => $transaction->amount,
                'payment_method_id' => $transaction->payment_method_id,
                'affects_physical_cash' => $transaction->affects_physical_cash,
                'reference' => $transaction->reference,
                'related_company_id' => $transaction->related_company_id,
                'description' => 'Ters kayıt · #'.$transaction->id.' · '.$reason,
                'occurred_at' => now(),
                'notes' => 'Orijinal işlem: '.$transaction->description,
            ], $actor);

            $reversal->forceFill(['reversal_of_id' => $transaction->id])->save();

            $this->audit->record('finance.cash.reverse', $transaction, [
                'reversal_id' => $reversal->id,
                'reason' => $reason,
            ], actor: $actor);

            return $reversal;
        });
    }

    /**
     * Filtreli kasa hareketleri (kasa ekranı).
     *
     * @return Collection<int, CashTransaction>
     */
    public function transactions(array $filters): Collection
    {
        $query = CashTransaction::query()
            ->with(['paymentMethod:id,code,name', 'company:id,legal_name', 'actor:id,name,display_color', 'reference'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if (! empty($filters['date_from'])) {
            $query->where('occurred_at', '>=', CarbonImmutable::parse($filters['date_from'], config('littclinic.timezone'))->startOfDay()->utc());
        }

        if (! empty($filters['date_to'])) {
            $query->where('occurred_at', '<=', CarbonImmutable::parse($filters['date_to'], config('littclinic.timezone'))->endOfDay()->utc());
        }

        if (! empty($filters['type'])) {
            $query->where('transaction_type', $filters['type']);
        }

        if (! empty($filters['actor_id'])) {
            $query->where('actor_id', (int) $filters['actor_id']);
        }

        if (! empty($filters['payment_method_id'])) {
            $query->where('payment_method_id', (int) $filters['payment_method_id']);
        }

        if (! empty($filters['company_id'])) {
            $query->where('related_company_id', (int) $filters['company_id']);
        }

        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('description', 'like', $term)->orWhere('actor_display_name', 'like', $term));
        }

        return $query->limit(500)->get();
    }

    /**
     * Seçili dönem için gelir/gider/net ve ödeme yöntemi dağılımı.
     *
     * @return array<string, mixed>
     */
    public function overview(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $start = $from->setTimezone($timezone)->startOfDay()->utc();
        $end = $to->setTimezone($timezone)->endOfDay()->utc();

        $transactions = CashTransaction::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->get();

        $income = $transactions->where('direction', 'in');
        $expense = $transactions->where('direction', 'out');

        $incomeTotal = round($income->sum(fn (CashTransaction $transaction) => (float) $transaction->amount), 2);
        $expenseTotal = round($expense->sum(fn (CashTransaction $transaction) => (float) $transaction->amount), 2);

        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (PaymentMethod $method) use ($transactions) {
                $methodTransactions = $transactions->where('payment_method_id', $method->id);
                $methodIncome = round($methodTransactions->where('direction', 'in')->sum(fn (CashTransaction $transaction) => (float) $transaction->amount), 2);
                $methodExpense = round($methodTransactions->where('direction', 'out')->sum(fn (CashTransaction $transaction) => (float) $transaction->amount), 2);

                return [
                    'payment_method_id' => $method->id,
                    'code' => $method->code,
                    'name' => $method->name,
                    'income' => number_format($methodIncome, 2, '.', ''),
                    'expense' => number_format($methodExpense, 2, '.', ''),
                    'net' => number_format(round($methodIncome - $methodExpense, 2), 2, '.', ''),
                    'affects_physical_cash' => $method->affects_physical_cash,
                ];
            })
            ->values()
            ->all();

        return [
            'from' => $start->setTimezone($timezone)->toDateString(),
            'to' => $end->setTimezone($timezone)->toDateString(),
            'total_income' => number_format($incomeTotal, 2, '.', ''),
            'total_expense' => number_format($expenseTotal, 2, '.', ''),
            'net' => number_format(round($incomeTotal - $expenseTotal, 2), 2, '.', ''),
            'income_count' => $income->count(),
            'expense_count' => $expense->count(),
            'methods' => $methods,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(CarbonImmutable $date): array
    {
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $day = $date->setTimezone($timezone);
        $start = $day->startOfDay()->utc();
        $end = $day->endOfDay()->utc();

        $dayTransactions = CashTransaction::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->get();

        $physical = $dayTransactions->where('affects_physical_cash', true);

        $cashIn = round($physical->where('direction', 'in')->sum(fn ($t) => (float) $t->amount), 2);
        $cashOut = round($physical->where('direction', 'out')->sum(fn ($t) => (float) $t->amount), 2);

        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function (PaymentMethod $method) use ($dayTransactions) {
                $net = $dayTransactions
                    ->where('payment_method_id', $method->id)
                    ->sum(fn (CashTransaction $t) => ($t->direction === 'in' ? 1 : -1) * (float) $t->amount);

                return [
                    'payment_method_id' => $method->id,
                    'code' => $method->code,
                    'name' => $method->name,
                    'net' => number_format(round($net, 2), 2, '.', ''),
                    'affects_physical_cash' => $method->affects_physical_cash,
                ];
            })
            ->values()
            ->all();

        // Beklenen nakit: günün sonuna kadar birikimli fiziksel nakit bakiyesi.
        $expectedCash = CashTransaction::query()
            ->where('occurred_at', '<=', $end)
            ->where('affects_physical_cash', true)
            ->get()
            ->sum(fn (CashTransaction $t) => ($t->direction === 'in' ? 1 : -1) * (float) $t->amount);

        $closing = CashClosing::query()
            ->where('cash_register_id', $this->currentRegister()->id)
            ->whereDate('closing_date', $day->toDateString())
            ->first();

        return [
            'date' => $day->toDateString(),
            'cash_in' => number_format($cashIn, 2, '.', ''),
            'cash_out' => number_format($cashOut, 2, '.', ''),
            'net_cash' => number_format(round($cashIn - $cashOut, 2), 2, '.', ''),
            'expected_cash' => number_format(round($expectedCash, 2), 2, '.', ''),
            'methods' => $methods,
            'closing' => $closing ? $this->closingPayload($closing) : null,
        ];
    }

    /**
     * Gün sonu kapanışı: beklenen/sayılan nakit, fark, POS/havale toplamları.
     * Aynı gün ikinci kapanış REDDEDİLİR (kilit).
     *
     * @return array<string, mixed>
     */
    public function close(CarbonImmutable $date, string $countedCash, ?string $notes, User $actor): array
    {
        $register = $this->currentRegister();
        $timezone = config('littclinic.timezone', 'Europe/Istanbul');
        $day = $date->setTimezone($timezone)->toDateString();

        $exists = CashClosing::query()
            ->where('cash_register_id', $register->id)
            ->whereDate('closing_date', $day)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'closing_date' => ['Bu gün için kasa kapanışı zaten yapılmış; kilitli. Düzeltmeler yeni düzeltme kaydıyla yapılır.'],
            ]);
        }

        $summary = $this->summary(CarbonImmutable::parse($day, $timezone));

        $expected = (float) $summary['expected_cash'];
        $counted = round((float) $countedCash, 2);

        $netByMethod = collect($summary['methods'])->keyBy('code');

        $posTotal = (float) ($netByMethod['pos']['net'] ?? 0);
        $transferTotal = (float) ($netByMethod['transfer']['net'] ?? 0);
        $otherTotal = (float) ($netByMethod['other']['net'] ?? 0);

        $closing = DB::transaction(function () use ($register, $day, $expected, $counted, $posTotal, $transferTotal, $otherTotal, $notes, $actor, $summary): CashClosing {
            $closing = CashClosing::query()->create([
                'cash_register_id' => $register->id,
                'closing_date' => $day,
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'cash_difference' => round($counted - $expected, 2),
                'pos_total' => $posTotal,
                'transfer_total' => $transferTotal,
                'other_total' => $otherTotal,
                'notes' => $notes,
                'status' => CashClosing::STATUS_CLOSED,
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ]);

            foreach ($summary['methods'] as $method) {
                $expectedAmount = (float) $method['net'];
                $countedAmount = $method['affects_physical_cash'] ? $counted : $expectedAmount;

                $closing->details()->create([
                    'payment_method_id' => $method['payment_method_id'],
                    'expected_amount' => $expectedAmount,
                    'counted_amount' => $countedAmount,
                    'difference' => round($countedAmount - $expectedAmount, 2),
                ]);
            }

            // Günün hareketleri kapanışa bağlanır (izlenebilirlik).
            // İş günü Europe/Istanbul sınırlarına göre UTC aralığı kullanılır.
            $dayStart = CarbonImmutable::parse($day, config('littclinic.timezone', 'Europe/Istanbul'))->startOfDay()->utc();
            $dayEnd = CarbonImmutable::parse($day, config('littclinic.timezone', 'Europe/Istanbul'))->endOfDay()->utc();

            CashTransaction::query()
                ->where('cash_register_id', $register->id)
                ->whereBetween('occurred_at', [$dayStart, $dayEnd])
                ->update(['cash_closing_id' => $closing->id]);

            return $closing;
        });

        $this->audit->record('finance.cash.close', $closing, [
            'expected_cash' => $expected,
            'counted_cash' => $counted,
            'difference' => round($counted - $expected, 2),
        ], actor: $actor);

        return $this->closingPayload($closing->fresh());
    }

    /**
     * Kapanış onayı/reddi (finans.cash.approve yetkisi).
     *
     * @return array<string, mixed>
     */
    public function approve(CashClosing $closing, string $decision, ?string $notes, User $actor): array
    {
        if ($closing->status !== CashClosing::STATUS_CLOSED) {
            throw ValidationException::withMessages(['closing' => ['Yalnızca onay bekleyen kapanış işlem görebilir.']]);
        }

        $status = $decision === 'approved' ? CashClosing::STATUS_APPROVED : CashClosing::STATUS_REJECTED;

        DB::transaction(function () use ($closing, $status, $notes, $actor, $decision): void {
            $closing->forceFill([
                'status' => $status,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            $closing->approvals()->create([
                'approved_by' => $actor->id,
                'decision' => $decision,
                'notes' => $notes,
            ]);
        });

        $this->audit->record('finance.cash.approve', $closing, ['decision' => $decision], actor: $actor);

        return $this->closingPayload($closing->fresh());
    }

    /**
     * Kapanış sonrası düzeltme: eski kayıt değiştirilmez; yeni düzeltme
     * hareketi oluşur ve audit log'a yazılır.
     *
     * @return array<string, mixed>
     */
    public function correction(CashClosing $closing, string $amount, string $direction, string $description, User $actor): array
    {
        if (! $closing->isLocked()) {
            throw ValidationException::withMessages(['closing' => ['Kapanış kilitli değil; düzeltme yerine kapanışı düzenleyin.']]);
        }

        $transaction = $this->record([
            'cash_register_id' => $closing->cash_register_id,
            'transaction_type' => CashTransactionType::Correction,
            'direction' => $direction,
            'amount' => $amount,
            'affects_physical_cash' => $direction === 'in' || $direction === 'out',
            'description' => 'Kapanış düzeltmesi ('.$closing->closing_date->format('d.m.Y').'): '.$description,
            'occurred_at' => now(),
            'cash_closing_id' => $closing->id,
        ], $actor);

        $this->audit->record('finance.cash.correction', $closing, [
            'transaction_id' => $transaction->id,
            'amount' => $amount,
            'direction' => $direction,
            'description' => $description,
        ], actor: $actor);

        return [
            'id' => $transaction->id,
            'amount' => $transaction->amount,
            'direction' => $transaction->direction,
            'description' => $transaction->description,
            'occurred_at' => $transaction->occurred_at?->toIso8601String(),
        ];
    }

    /**
     * Şirketler arası transfer: GİDER DEĞİLDİR; ayrı işlem türü olarak
     * out+in çifti oluşturur (fiziksel nakdi etkilemez).
     *
     * @return array{transfer_group: string, out: int, in: int}
     */
    public function transfer(int $fromCompanyId, int $toCompanyId, string $amount, ?string $notes, User $actor): array
    {
        if ($fromCompanyId === $toCompanyId) {
            throw ValidationException::withMessages(['to_company_id' => ['Aynı şirkete transfer yapılamaz.']]);
        }

        $from = Company::query()->findOrFail($fromCompanyId);
        $to = Company::query()->findOrFail($toCompanyId);
        $group = (string) Str::uuid();

        return DB::transaction(function () use ($from, $to, $amount, $notes, $actor, $group): array {
            $out = $this->record([
                'transaction_type' => CashTransactionType::TransferOut,
                'direction' => 'out',
                'amount' => $amount,
                'affects_physical_cash' => false,
                'related_company_id' => $from->id,
                'description' => 'Şirketler arası transfer · '.$from->legal_name.' → '.$to->legal_name,
                'transfer_group' => $group,
                'notes' => $notes,
            ], $actor);

            $in = $this->record([
                'transaction_type' => CashTransactionType::TransferIn,
                'direction' => 'in',
                'amount' => $amount,
                'affects_physical_cash' => false,
                'related_company_id' => $to->id,
                'description' => 'Şirketler arası transfer · '.$from->legal_name.' → '.$to->legal_name,
                'transfer_group' => $group,
                'notes' => $notes,
            ], $actor);

            $this->audit->record('finance.cash.transfer', null, [
                'transfer_group' => $group,
                'from_company_id' => $from->id,
                'to_company_id' => $to->id,
                'amount' => $amount,
            ], actor: $actor);

            return ['transfer_group' => $group, 'out' => $out->id, 'in' => $in->id];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function closingPayload(CashClosing $closing): array
    {
        $closing->loadMissing(['details.paymentMethod', 'closedBy:id,name', 'approvedBy:id,name', 'approvals.approver:id,name']);

        return [
            'id' => $closing->id,
            'closing_date' => $closing->closing_date?->toDateString(),
            'expected_cash' => $closing->expected_cash,
            'counted_cash' => $closing->counted_cash,
            'cash_difference' => $closing->cash_difference,
            'pos_total' => $closing->pos_total,
            'transfer_total' => $closing->transfer_total,
            'other_total' => $closing->other_total,
            'notes' => $closing->notes,
            'status' => $closing->status,
            'closed_by' => $closing->closedBy?->name,
            'closed_at' => $closing->closed_at?->toIso8601String(),
            'approved_by' => $closing->approvedBy?->name,
            'approved_at' => $closing->approved_at?->toIso8601String(),
            'details' => $closing->details->map(fn ($detail) => [
                'payment_method' => $detail->paymentMethod?->name,
                'code' => $detail->paymentMethod?->code,
                'expected_amount' => $detail->expected_amount,
                'counted_amount' => $detail->counted_amount,
                'difference' => $detail->difference,
            ]),
            'approvals' => $closing->approvals->map(fn ($approval) => [
                'decision' => $approval->decision,
                'by' => $approval->approver?->name,
                'notes' => $approval->notes,
                'at' => $approval->created_at?->toIso8601String(),
            ]),
        ];
    }

    /**
     * Kasa ekranı için satır çıktısı.
     *
     * @return array<string, mixed>
     */
    public function transactionPayload(CashTransaction $transaction): array
    {
        $reference = $transaction->reference;

        $invoiceStatus = null;
        if ($reference instanceof SupplierPayment) {
            $invoiceStatus = $reference->invoice?->status?->value;
        } elseif ($reference instanceof PatientPayment) {
            $invoiceStatus = $reference->allocations()->with('invoice')->get()
                ->map(fn ($allocation) => $allocation->invoice?->status?->value)
                ->unique()
                ->implode(',') ?: null;
        }

        return [
            'id' => $transaction->id,
            'occurred_at' => $transaction->occurred_at?->toIso8601String(),
            'transaction_type' => $transaction->transaction_type->value,
            'transaction_type_label' => $transaction->transaction_type->label(),
            'direction' => $transaction->direction,
            'signed_amount' => number_format(($transaction->direction === 'in' ? 1 : -1) * (float) $transaction->amount, 2, '.', ''),
            'amount' => $transaction->amount,
            'description' => $transaction->description,
            'payment_method' => $transaction->paymentMethod?->name,
            'payment_method_code' => $transaction->paymentMethod?->code,
            'notes' => $transaction->notes,
            'affects_physical_cash' => $transaction->affects_physical_cash,
            'company' => $transaction->company ? ['id' => $transaction->company->id, 'name' => $transaction->company->legal_name] : null,
            'actor' => [
                'id' => $transaction->actor_id,
                'name' => $transaction->actor_display_name,
                'color' => $transaction->actor_display_color,
            ],
            'invoice_status' => $invoiceStatus,
            'is_reversal' => $transaction->reversal_of_id !== null,
        ];
    }
}
