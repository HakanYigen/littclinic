<?php

namespace Tests\Feature\Modules\Finance;

use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Company;
use Database\Seeders\FinanceDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Faz 6 kabul: parçalı tahsilat, doğru bakiye, ödeme dağıtımı, iptal/ters
 * kayıt geçmişi, POS'un nakit bakiyesini artırmaması, idempotency.
 */
class PatientAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceDefaultsSeeder::class);
    }

    private function cash(): PaymentMethod
    {
        return PaymentMethod::query()->where('code', 'cash')->firstOrFail();
    }

    private function pos(): PaymentMethod
    {
        return PaymentMethod::query()->where('code', 'pos')->firstOrFail();
    }

    private function createInvoice(Patient $patient, int $quantity = 2, float $unit = 500): int
    {
        return $this->postJson("/api/v1/patients/{$patient->id}/invoices", [
            'items' => [
                ['description' => 'Fizyoterapi', 'quantity' => $quantity, 'unit_amount' => $unit],
            ],
        ])->assertCreated()->json('data.id');
    }

    public function test_partial_payment_updates_invoice_and_balance(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $invoiceId = $this->createInvoice($patient); // 1000

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 400,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated();

        $invoice = PatientInvoice::query()->findOrFail($invoiceId);
        $this->assertSame('400.00', $invoice->paid_amount);
        $this->assertSame('partially_paid', $invoice->status->value);

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.balance', '600.00');

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 600,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated();

        $this->assertSame('paid', $invoice->fresh()->status->value);
    }

    public function test_payment_can_be_attributed_to_paying_company(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $this->createInvoice($patient);

        $company = Company::query()->create([
            'legal_name' => 'Acme Sağlık A.Ş.',
            'is_active' => true,
        ]);

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 400,
            'payment_method_id' => $this->cash()->id,
            'paying_company_id' => $company->id,
        ])->assertCreated();

        $payment = PatientPayment::query()->firstOrFail();

        $this->assertSame($company->id, $payment->paying_company_id);
        $this->assertDatabaseHas('cash_transactions', [
            'reference_type' => PatientPayment::class,
            'reference_id' => $payment->id,
            'related_company_id' => $company->id,
        ]);
    }

    public function test_payment_can_issue_company_invoice_and_appears_in_report(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $invoiceId = $this->createInvoice($patient);

        $company = Company::query()->create([
            'legal_name' => 'Acme Sağlık A.Ş.',
            'is_active' => true,
        ]);

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 400,
            'payment_method_id' => $this->cash()->id,
            'paying_company_id' => $company->id,
            'invoice_issued' => true,
            'invoice_no' => 'FTR-100',
            'invoice_date' => now()->setTimezone('Europe/Istanbul')->toDateString(),
        ])->assertCreated();

        $this->assertDatabaseHas('company_invoice_records', [
            'invoiceable_type' => PatientInvoice::class,
            'invoiceable_id' => $invoiceId,
            'company_id' => $company->id,
            'invoice_no' => 'FTR-100',
            'status' => 'issued',
        ]);

        $this->getJson('/api/v1/patient-invoices/invoiced')
            ->assertOk()
            ->assertJsonPath('data.0.patient.full_name', $patient->full_name)
            ->assertJsonPath('data.0.company.legal_name', 'Acme Sağlık A.Ş.')
            ->assertJsonPath('data.0.invoice_no', 'FTR-100');
    }

    public function test_invoice_issued_requires_company(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $this->createInvoice($patient);

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 400,
            'payment_method_id' => $this->cash()->id,
            'invoice_issued' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('paying_company_id');
    }

    public function test_overpayment_is_accepted_and_excess_is_recorded_as_advance(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $invoiceId = $this->createInvoice($patient); // 1000

        $payment = $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 1500,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated()
            ->assertJsonPath('data.amount', '1500.00')
            ->assertJsonPath('data.advance_amount', '500.00')
            ->json('data');

        // Faturaya 1000 dağıtıldı, fatura kapandı; 500 avans kaldı.
        $invoice = PatientInvoice::query()->findOrFail($invoiceId);
        $this->assertSame('1000.00', $invoice->paid_amount);
        $this->assertSame('paid', $invoice->status->value);

        $stored = PatientPayment::query()->with('allocations')->findOrFail($payment['id']);
        $this->assertSame('1500.00', $stored->amount);
        $this->assertSame(1000.0, (float) $stored->allocations->sum('amount'));
        $this->assertSame(500.0, $stored->advanceAmount());

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.balance', '0.00')
            ->assertJsonPath('data.credit', '500.00')
            ->assertJsonPath('data.payments.0.advance_amount', '500.00');

        // Kasa tahsilatın tamamını alır.
        $this->assertSame('1500.00', $this->getJson('/api/v1/cash/summary')->assertOk()->json('data.net_cash'));
    }

    public function test_payment_without_invoice_is_advance_and_offsets_future_invoices(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();

        // Açık fatura yokken tahsilat kabul edilir ve tamamı avans olur.
        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 1200,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated()
            ->assertJsonPath('data.advance_amount', '1200.00')
            ->assertJsonPath('data.allocations', []);

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.balance', '0.00')
            ->assertJsonPath('data.credit', '1200.00');

        // Yeni fatura 700 → avansın 700'ü mahsup edilir, fatura kapanır, 500 avans kalır.
        $first = PatientInvoice::query()->findOrFail($this->createInvoice($patient, 1, 700));
        $this->assertSame('700.00', $first->paid_amount);
        $this->assertSame('paid', $first->status->value);

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.balance', '0.00')
            ->assertJsonPath('data.credit', '500.00');

        // İkinci fatura 800 → 500 avans mahsup edilir, 300 açık bakiye kalır.
        $second = PatientInvoice::query()->findOrFail($this->createInvoice($patient, 1, 800));
        $this->assertSame('500.00', $second->paid_amount);
        $this->assertSame('partially_paid', $second->status->value);

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.balance', '300.00')
            ->assertJsonPath('data.credit', '0.00');

        // Kalan 300 tahsil edilince fatura kapanır.
        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 300,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated()->assertJsonPath('data.advance_amount', '0.00');

        $this->assertSame('paid', $second->fresh()->status->value);
    }

    public function test_cancelling_advance_payment_removes_patient_credit(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();

        $paymentId = $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 500,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated()->json('data.id');

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.credit', '500.00');

        $this->postJson("/api/v1/patient-payments/{$paymentId}/cancel", ['reason' => 'Yanlış tahsilat'])
            ->assertOk();

        $this->getJson("/api/v1/patients/{$patient->id}/invoices")
            ->assertOk()
            ->assertJsonPath('data.credit', '0.00')
            ->assertJsonPath('data.balance', '0.00');

        $this->assertSame('0.00', $this->getJson('/api/v1/cash/summary')->assertOk()->json('data.net_cash'));
    }

    public function test_explicit_allocation_must_match_payment_and_remaining(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $invoiceId = $this->createInvoice($patient);

        // Dağıtım toplamı ödeme tutarından farklı → red
        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 500,
            'payment_method_id' => $this->cash()->id,
            'allocations' => [['patient_invoice_id' => $invoiceId, 'amount' => 400]],
        ])->assertUnprocessable()->assertJsonValidationErrors('allocations');

        // Kalan borcu aşan dağıtım → red
        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 1500,
            'payment_method_id' => $this->cash()->id,
            'allocations' => [['patient_invoice_id' => $invoiceId, 'amount' => 1500]],
        ])->assertUnprocessable();

        // Geçerli dağıtım
        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 500,
            'payment_method_id' => $this->cash()->id,
            'allocations' => [['patient_invoice_id' => $invoiceId, 'amount' => 500]],
        ])->assertCreated();
    }

    public function test_duplicate_payment_request_with_same_key_creates_one_payment(): void
    {
        $admin = $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $this->createInvoice($patient);

        $payload = ['amount' => 300, 'payment_method_id' => $this->cash()->id];

        $first = $this->withHeaders(['Idempotency-Key' => 'odeme-1'])
            ->postJson("/api/v1/patients/{$patient->id}/payments", $payload)
            ->assertCreated()
            ->json('data');

        Sanctum::actingAs($admin);
        $second = $this->withHeaders(['Idempotency-Key' => 'odeme-1'])
            ->postJson("/api/v1/patients/{$patient->id}/payments", $payload)
            ->assertCreated()
            ->json('data');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, PatientPayment::query()->count());
        $this->assertSame(1, CashTransaction::query()->count());
    }

    public function test_pos_payment_does_not_increase_physical_cash(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $this->createInvoice($patient);

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 500,
            'payment_method_id' => $this->pos()->id,
        ])->assertCreated();

        $summary = $this->getJson('/api/v1/cash/summary')->assertOk()->json('data');

        $this->assertSame('0.00', $summary['net_cash']);
        $this->assertSame('0.00', $summary['cash_in']);

        $pos = collect($summary['methods'])->firstWhere('code', 'pos');
        $this->assertSame('500.00', $pos['net']);
    }

    public function test_cash_payment_appears_in_cash_summary(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $this->createInvoice($patient);

        $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 250,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated();

        $summary = $this->getJson('/api/v1/cash/summary')->assertOk()->json('data');

        $this->assertSame('250.00', $summary['net_cash']);
        $this->assertSame('250.00', $summary['expected_cash']);
    }

    public function test_cancel_payment_reverses_allocations_and_cash(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create();
        $invoiceId = $this->createInvoice($patient);

        $paymentId = $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 400,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated()->json('data.id');

        // Ters kayıt yetkisi admin'de (D-049)
        $this->actingAsRole('business_admin');

        $this->postJson("/api/v1/patient-payments/{$paymentId}/cancel", ['reason' => 'Yanlış hasta seçildi'])
            ->assertOk();

        $invoice = PatientInvoice::query()->findOrFail($invoiceId);
        $this->assertSame('0.00', $invoice->paid_amount);
        $this->assertSame('open', $invoice->status->value);
        $this->assertSame('cancelled', PatientPayment::query()->findOrFail($paymentId)->status);

        // Orijinal kayıt silinmedi; ters kayıt oluştu
        $this->assertSame(2, CashTransaction::query()->count());
        $this->assertSame('0.00', $this->getJson('/api/v1/cash/summary')->json('data.net_cash'));
    }

    public function test_non_admin_roles_cannot_manage_payments(): void
    {
        $patient = Patient::factory()->create();

        // staff, kasiyer ve finans yöneticisi: finans erişimi yok (D-049)
        foreach (['staff', 'cashier', 'finance_manager'] as $role) {
            $this->actingAsRole($role);

            $this->postJson("/api/v1/patients/{$patient->id}/payments", [
                'amount' => 100,
                'payment_method_id' => $this->cash()->id,
            ])->assertForbidden();
        }

        // Admin tahsilat yapar ve ters kayıtla iptal eder
        $this->actingAsRole('business_admin');

        $invoiceId = $this->createInvoice($patient);
        $this->assertSame(0.0, (float) PatientInvoice::query()->findOrFail($invoiceId)->paid_amount);

        $paymentId = $this->postJson("/api/v1/patients/{$patient->id}/payments", [
            'amount' => 100,
            'payment_method_id' => $this->cash()->id,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/patient-payments/{$paymentId}/cancel", ['reason' => 'Test iptali'])->assertOk();
    }
}
