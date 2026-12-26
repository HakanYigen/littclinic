<?php

namespace Tests\Feature\Modules\Finance;

use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\ExpenseCategory;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Finance\Models\Supplier;
use App\Modules\Finance\Models\SupplierInvoice;
use App\Modules\Finance\Services\CashService;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Company;
use Database\Seeders\FinanceDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EK ŞARTNAME Modül 3 + 5 kabul testleri: şirket bazlı gider, üç kavramın
 * ayrılığı, kısmi tedarikçi ödemeleri, çift sayım yok, transfer gider değil,
 * kasa kapanışı/onayı/kilit/düzeltme.
 */
class CashAndExpenseTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private Supplier $supplier;

    private PaymentMethod $cash;

    private PaymentMethod $pos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceDefaultsSeeder::class);

        $this->companyA = Company::query()->create(['legal_name' => 'A Şirketi']);
        $this->companyB = Company::query()->create(['legal_name' => 'B Şirketi']);
        $this->supplier = Supplier::query()->create(['name' => 'X Medikal']);
        $this->cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $this->pos = PaymentMethod::query()->where('code', 'pos')->firstOrFail();
    }

    private function createExpense(array $overrides = []): array
    {
        $this->actingAsRole('business_admin');

        return $this->postJson('/api/v1/expenses', array_merge([
            'description' => 'Medikal malzeme alımı',
            'expense_category_id' => ExpenseCategory::query()->first()->id,
            'amount' => 10000,
            'payment_method_id' => $this->cash->id,
            'paying_company_id' => $this->companyA->id,
            'supplier_id' => $this->supplier->id,
            'invoice_issued' => true,
            'invoice_company_id' => $this->companyB->id,
            'invoice_no' => 'INV-100',
            'invoice_date' => '2026-12-01',
        ], $overrides))->assertCreated()->json('data');
    }

    public function test_expense_keeps_three_company_concepts_separate(): void
    {
        $expense = $this->createExpense();

        // Tedarikçi faturası: fatura şirketi B
        $invoice = SupplierInvoice::query()->findOrFail($expense['id']);
        $this->assertSame($this->companyB->id, $invoice->invoice_company_id);
        $this->assertSame('paid', $invoice->status->value);

        // Ödeme: ödeyen şirket A
        $this->assertDatabaseHas('supplier_payments', [
            'supplier_invoice_id' => $invoice->id,
            'paying_company_id' => $this->companyA->id,
            'amount' => 10000,
        ]);

        // Kasa hareketi: A şirketi etiketiyle
        $this->assertDatabaseHas('cash_transactions', [
            'transaction_type' => 'supplier_payment',
            'direction' => 'out',
            'amount' => 10000,
            'related_company_id' => $this->companyA->id,
        ]);

        // Fatura kaydı B şirketi adına, kesilmiş
        $this->assertDatabaseHas('company_invoice_records', [
            'invoiceable_id' => $invoice->id,
            'company_id' => $this->companyB->id,
            'status' => 'issued',
            'invoice_no' => 'INV-100',
        ]);
    }

    public function test_supplier_partial_payments_track_remaining_debt(): void
    {
        $this->actingAsRole('business_admin');

        $invoice = $this->postJson('/api/v1/supplier-invoices', [
            'supplier_id' => $this->supplier->id,
            'invoice_date' => '2026-12-02',
            'items' => [['description' => 'Sarf malzeme', 'quantity' => 3, 'unit_amount' => 1000]],
        ])->assertCreated()->json('data');

        $this->assertSame('3000.00', $invoice['total_amount']);

        $this->postJson('/api/v1/supplier-payments', [
            'supplier_invoice_id' => $invoice['id'],
            'amount' => 1000,
            'payment_method_id' => $this->cash->id,
            'paying_company_id' => $this->companyA->id,
        ])->assertCreated()->assertJsonPath('data.invoice_remaining', '2000.00');

        // Kalan borç aşan ödeme reddedilir
        $this->postJson('/api/v1/supplier-payments', [
            'supplier_invoice_id' => $invoice['id'],
            'amount' => 2500,
            'payment_method_id' => $this->cash->id,
        ])->assertUnprocessable();

        $this->getJson('/api/v1/suppliers')
            ->assertOk()
            ->assertJsonPath('data.0.remaining_debt', '2000.00');
    }

    public function test_expense_report_does_not_double_count_invoice_and_payment(): void
    {
        $this->createExpense();
        $this->createExpense(['amount' => 3000, 'invoice_no' => 'INV-101']);

        $this->actingAsRole('business_admin');

        $report = $this->getJson('/api/v1/finance/reports/company-expenses')->assertOk()->json('data');

        // İki fatura toplamı 13.000; ödeme toplamı ayrı alan (çift sayım yok)
        $this->assertSame('13000.00', $report['totals']['invoice_total']);
        $this->assertSame('13000.00', $report['totals']['paid_total']);
        $this->assertSame(2, $report['totals']['invoice_count']);
    }

    public function test_report_lists_payer_different_from_invoice_company(): void
    {
        $this->createExpense();

        $this->actingAsRole('business_admin');

        $report = $this->getJson('/api/v1/finance/reports/company-expenses')->assertOk()->json('data');

        $this->assertCount(1, $report['payer_differs_from_invoice_company']);
        $this->assertSame('A Şirketi', $report['payer_differs_from_invoice_company'][0]['paying_company']);
        $this->assertSame('B Şirketi', $report['payer_differs_from_invoice_company'][0]['invoice_company']);
    }

    public function test_company_transfer_is_not_an_expense(): void
    {
        $this->actingAsRole('business_admin');

        $before = $this->getJson('/api/v1/finance/reports/company-expenses')->json('data.totals.invoice_total');

        $this->postJson('/api/v1/cash/transfers', [
            'from_company_id' => $this->companyA->id,
            'to_company_id' => $this->companyB->id,
            'amount' => 5000,
        ])->assertCreated();

        $this->assertSame(2, CashTransaction::query()->whereIn('transaction_type', ['transfer_in', 'transfer_out'])->count());

        // Transfer nakit bakiyesini ve gider toplamını değiştirmez
        $summary = $this->getJson('/api/v1/cash/summary')->json('data');
        $this->assertSame('0.00', $summary['net_cash']);

        $after = $this->getJson('/api/v1/finance/reports/company-expenses')->json('data.totals.invoice_total');
        $this->assertSame($before, $after);
    }

    public function test_closing_calculates_difference_and_locks_day(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $this->postJson("/api/v1/patients/{$patient->id}/invoices", [
            'items' => [['description' => 'Hizmet', 'unit_amount' => 1000]],
        ])->assertCreated();

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 1000,
            'payment_method_id' => $this->cash->id,
        ])->assertCreated();

        // POS tahsilatı ayrı hastada (fiziksel nakdi etkilemez)
        $patient2 = Patient::factory()->create();
        $this->postJson("/api/v1/patients/{$patient2->id}/invoices", [
            'items' => [['description' => 'Hizmet 2', 'unit_amount' => 250]],
        ])->assertCreated();

        $this->postJson("/api/v1/patients/{$patient2->id}/payments", [
            'amount' => 250,
            'payment_method_id' => $this->pos->id,
        ])->assertCreated();

        $this->actingAsRole('business_admin');

        // İş günü Europe/Istanbul'a göre (UTC gece yarısı civarında kayabilir)
        $today = now()->setTimezone('Europe/Istanbul')->toDateString();

        $closing = $this->postJson('/api/v1/cash/closings', [
            'closing_date' => $today,
            'counted_cash' => 950,
            'notes' => 'Sayım eksiği',
        ])->assertCreated()->json('data');

        $this->assertSame('1000.00', $closing['expected_cash']);
        $this->assertSame('950.00', $closing['counted_cash']);
        $this->assertSame('-50.00', $closing['cash_difference']);
        $this->assertSame('250.00', $closing['pos_total']);

        // Kilit: aynı gün ikinci kapanış reddedilir
        $this->postJson('/api/v1/cash/closings', [
            'closing_date' => $today,
            'counted_cash' => 1000,
        ])->assertUnprocessable()->assertJsonValidationErrors('closing_date');

        // Onay
        $closingId = $closing['id'];
        $this->postJson("/api/v1/cash/closings/{$closingId}/approve", ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // İkinci onay reddedilir
        $this->postJson("/api/v1/cash/closings/{$closingId}/approve", ['decision' => 'approved'])
            ->assertUnprocessable();
    }

    public function test_closing_requires_approval_permission(): void
    {
        $this->actingAsRole('business_admin');

        // İş günü Europe/Istanbul'a göre (UTC gece yarısı civarında kayabilir)
        $today = now()->setTimezone('Europe/Istanbul')->toDateString();

        $closingId = $this->postJson('/api/v1/cash/closings', [
            'closing_date' => $today,
            'counted_cash' => 0,
        ])->assertCreated()->json('data.id');

        $this->actingAsRole('cashier'); // cashier'da finance.cash.approve yok

        $this->postJson("/api/v1/cash/closings/{$closingId}/approve", ['decision' => 'approved'])
            ->assertForbidden();
    }

    public function test_correction_after_closing_creates_new_audited_record(): void
    {
        $this->actingAsRole('business_admin');

        // İş günü Europe/Istanbul'a göre (UTC gece yarısı civarında kayabilir)
        $today = now()->setTimezone('Europe/Istanbul')->toDateString();

        $closing = $this->postJson('/api/v1/cash/closings', [
            'closing_date' => $today,
            'counted_cash' => 0,
        ])->assertCreated()->json('data');

        $originalCount = CashTransaction::query()->count();

        $this->postJson("/api/v1/cash/closings/{$closing['id']}/corrections", [
            'amount' => 50,
            'direction' => 'in',
            'description' => 'Unutulan tahsilat',
        ])->assertCreated();

        // Eski kapanış değişmez; yeni hareket eklenir
        $this->assertSame($originalCount + 1, CashTransaction::query()->count());
        $this->assertDatabaseHas('cash_transactions', [
            'transaction_type' => 'correction',
            'amount' => 50,
            'cash_closing_id' => $closing['id'],
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'finance.cash.correction',
            'subject_id' => $closing['id'],
        ]);

        $this->assertSame(
            $closing['counted_cash'],
            CashClosing::query()->findOrFail($closing['id'])->counted_cash,
        );
    }

    public function test_cash_overview_totals_and_payment_method_breakdown(): void
    {
        $actor = $this->actingAsRole('business_admin');
        $register = app(CashService::class)->currentRegister();
        $today = now()->utc();

        $transaction = fn (string $type, string $direction, float $amount, int $methodId, bool $physical, string $description) => CashTransaction::query()->create([
            'cash_register_id' => $register->id,
            'transaction_type' => $type,
            'direction' => $direction,
            'amount' => $amount,
            'payment_method_id' => $methodId,
            'affects_physical_cash' => $physical,
            'description' => $description,
            'actor_id' => $actor->id,
            'actor_display_name' => $actor->name,
            'actor_display_color' => $actor->display_color,
            'occurred_at' => $today,
        ]);

        $transaction('patient_payment', 'in', 1500, $this->cash->id, true, 'Nakit tahsilat');
        $transaction('patient_payment', 'in', 500, $this->pos->id, false, 'POS tahsilat');
        $transaction('expense', 'out', 200, $this->cash->id, true, 'Nakit gider');

        $date = now()->setTimezone('Europe/Istanbul')->toDateString();

        $data = $this->getJson("/api/v1/cash/overview?date_from={$date}&date_to={$date}")
            ->assertOk()
            ->json('data');

        $this->assertSame('2000.00', $data['total_income']);
        $this->assertSame('200.00', $data['total_expense']);
        $this->assertSame('1800.00', $data['net']);
        $this->assertSame(2, $data['income_count']);
        $this->assertSame(1, $data['expense_count']);

        $methods = collect($data['methods'])->keyBy('code');
        $this->assertSame('1300.00', $methods['cash']['net']);
        $this->assertSame('500.00', $methods['pos']['net']);
    }
}
