<?php

namespace Tests\Feature\Modules\Finance;

use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Finance\Models\Supplier;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Company;
use Database\Seeders\FinanceDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Personel kasa giriş/çıkış yetkisi (D-067): personel kasa bilgilerini
 * göremez; yalnızca manuel kasa giriş/çıkış kaydı oluşturabilir.
 */
class CashEntryTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $cash;

    private PaymentMethod $pos;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceDefaultsSeeder::class);
        $this->cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $this->pos = PaymentMethod::query()->where('code', 'pos')->firstOrFail();
        $this->company = Company::query()->create(['legal_name' => 'DD POS', 'is_active' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function createEntry(array $overrides = []): array
    {
        return $this->postJson('/api/v1/cash/entries', array_merge([
            'direction' => 'in',
            'amount' => 250,
            'payment_method_id' => $this->cash->id,
            'company_id' => $this->company->id,
            'description' => 'Kasa girişi testi',
            'notes' => 'Test notu',
        ], $overrides))->assertCreated()->json('data');
    }

    public function test_staff_roles_can_create_cash_in_and_cash_out_entries(): void
    {
        foreach (['reception', 'phlebotomist', 'cashier', 'finance_manager', 'staff'] as $role) {
            $actor = $this->actingAsRole($role);

            $in = $this->createEntry(['direction' => 'in', 'amount' => 250, 'payment_method_id' => $this->cash->id]);

            $this->assertSame('cash_in', $in['transaction_type']);
            $this->assertSame('Kasa Girişi', $in['transaction_type_label']);
            $this->assertSame('in', $in['direction']);
            $this->assertSame($actor->id, $in['actor']['id']);

            $this->assertDatabaseHas('cash_transactions', [
                'id' => $in['id'],
                'transaction_type' => 'cash_in',
                'direction' => 'in',
                'affects_physical_cash' => true,
                'actor_id' => $actor->id,
                'description' => 'Kasa girişi testi',
            ]);

            // POS çıkışı fiziksel nakit bakiyesini etkilemez
            $out = $this->createEntry([
                'direction' => 'out',
                'amount' => 100,
                'payment_method_id' => $this->pos->id,
                'description' => 'Kasa çıkışı testi',
            ]);

            $this->assertSame('cash_out', $out['transaction_type']);
            $this->assertSame('Kasa Çıkışı', $out['transaction_type_label']);
            $this->assertSame('out', $out['direction']);

            $this->assertDatabaseHas('cash_transactions', [
                'id' => $out['id'],
                'transaction_type' => 'cash_out',
                'direction' => 'out',
                'affects_physical_cash' => false,
                'actor_id' => $actor->id,
            ]);
        }

        $this->assertDatabaseCount('cash_transactions', 10);
    }

    public function test_staff_roles_cannot_view_cash_data_or_use_other_finance_endpoints(): void
    {
        $patient = Patient::factory()->create();
        $companyA = Company::query()->create(['legal_name' => 'A Şirketi']);
        $companyB = Company::query()->create(['legal_name' => 'B Şirketi']);
        $supplier = Supplier::query()->create(['name' => 'X Medikal']);

        foreach (['reception', 'phlebotomist', 'cashier', 'finance_manager', 'staff'] as $role) {
            $this->actingAsRole($role);

            $this->getJson('/api/v1/cash/transactions')->assertForbidden();
            $this->getJson('/api/v1/cash/overview')->assertForbidden();
            $this->getJson('/api/v1/cash/summary')->assertForbidden();
            $this->getJson('/api/v1/cash/closings')->assertForbidden();
            $this->postJson('/api/v1/cash/closings', [
                'closing_date' => now()->toDateString(),
                'counted_cash' => 100,
            ])->assertForbidden();
            $this->postJson('/api/v1/cash/transfers', [
                'from_company_id' => $companyA->id,
                'to_company_id' => $companyB->id,
                'amount' => 50,
            ])->assertForbidden();
            $this->getJson('/api/v1/companies')->assertForbidden();
            $this->getJson('/api/v1/expense-categories')->assertForbidden();
            $this->getJson('/api/v1/patient-invoices/invoiced')->assertForbidden();
            $this->getJson('/api/v1/suppliers')->assertForbidden();
            $this->postJson('/api/v1/expenses', [
                'description' => 'Yetkisiz gider denemesi',
                'amount' => 100,
                'payment_method_id' => $this->cash->id,
                'supplier_id' => $supplier->id,
            ])->assertForbidden();
            $this->postJson("/api/v1/patients/{$patient->id}/payments", [
                'amount' => 100,
                'payment_method_id' => $this->cash->id,
            ])->assertForbidden();
        }

        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_staff_can_list_payment_methods_for_entry_form(): void
    {
        $this->actingAsRole('staff');

        $this->getJson('/api/v1/payment-methods')
            ->assertOk()
            ->assertJsonFragment(['code' => 'cash'])
            ->assertJsonPath('companies.0.legal_name', 'DD POS')
            ->assertJsonStructure(['data' => [['id', 'code', 'name', 'affects_physical_cash']], 'companies' => [['id', 'legal_name']]]);
    }

    public function test_content_manager_has_no_cash_entry_permission(): void
    {
        $this->actingAsRole('content_manager');

        $this->getJson('/api/v1/payment-methods')->assertForbidden();
        $this->postJson('/api/v1/cash/entries', [
            'direction' => 'in',
            'amount' => 50,
            'payment_method_id' => $this->cash->id,
            'company_id' => $this->company->id,
            'description' => 'Yetkisiz deneme',
        ])->assertForbidden();
    }

    public function test_cash_entry_validation_errors(): void
    {
        $this->actingAsRole('staff');

        $this->postJson('/api/v1/cash/entries', [
            'direction' => 'sideways',
            'amount' => 0,
            'payment_method_id' => 999999,
            'company_id' => 999999,
            'description' => '',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['direction', 'amount', 'payment_method_id', 'company_id', 'description']);

        $this->assertDatabaseCount('cash_transactions', 0);
    }

    public function test_company_is_required_with_turkish_messages_and_stored_on_entry(): void
    {
        $this->actingAsRole('staff');

        $this->postJson('/api/v1/cash/entries', [
            'direction' => 'in',
            'amount' => 100,
            'payment_method_id' => $this->cash->id,
            'description' => '',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['company_id', 'description'])
            ->assertJsonPath('errors.company_id.0', 'Şirket seçilmelidir.')
            ->assertJsonPath('errors.description.0', 'Açıklama zorunludur.');

        $entry = $this->createEntry([
            'company_id' => $this->company->id,
            'description' => 'DD POS kasa girişi',
        ]);

        $this->assertSame('DD POS', $entry['company']['name']);
        $this->assertDatabaseHas('cash_transactions', [
            'id' => $entry['id'],
            'related_company_id' => $this->company->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'finance.cash.entry.create']);
    }

    public function test_cash_entry_is_idempotent_with_same_key(): void
    {
        $this->actingAsRole('staff');

        $payload = [
            'direction' => 'in',
            'amount' => 300,
            'payment_method_id' => $this->cash->id,
            'company_id' => $this->company->id,
            'description' => 'Mükerrer deneme',
        ];

        $first = $this->withHeader('Idempotency-Key', 'entry-key-1')
            ->postJson('/api/v1/cash/entries', $payload)
            ->assertCreated()
            ->json('data.id');

        $second = $this->withHeader('Idempotency-Key', 'entry-key-1')
            ->postJson('/api/v1/cash/entries', $payload)
            ->assertCreated()
            ->json('data.id');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('cash_transactions', 1);
    }

    public function test_staff_entries_feed_admin_cash_reports_and_audit(): void
    {
        $this->actingAsRole('staff');

        $this->createEntry(['direction' => 'in', 'amount' => 250, 'payment_method_id' => $this->cash->id, 'description' => 'Kasaya nakit eklendi']);
        $this->createEntry(['direction' => 'out', 'amount' => 100, 'payment_method_id' => $this->cash->id, 'description' => 'Kasadan nakit ödeme']);

        $this->assertDatabaseHas('audit_logs', ['action' => 'finance.cash.entry.create']);

        $this->actingAsRole('business_admin');

        $movements = collect($this->getJson('/api/v1/cash/transactions')->assertOk()->json('data'));
        $this->assertCount(2, $movements);
        $this->assertSame(['cash_in', 'cash_out'], $movements->pluck('transaction_type')->sort()->values()->all());

        $date = now()->setTimezone('Europe/Istanbul')->toDateString();

        $this->getJson("/api/v1/cash/overview?date_from={$date}&date_to={$date}")
            ->assertOk()
            ->assertJsonPath('data.total_income', '250.00')
            ->assertJsonPath('data.total_expense', '100.00')
            ->assertJsonPath('data.net', '150.00');

        $this->getJson("/api/v1/cash/summary?date={$date}")
            ->assertOk()
            ->assertJsonPath('data.cash_in', '250.00')
            ->assertJsonPath('data.cash_out', '100.00')
            ->assertJsonPath('data.net_cash', '150.00');
    }

    public function test_admin_can_also_create_manual_entry(): void
    {
        $this->actingAsRole('business_admin');

        $entry = $this->createEntry(['description' => 'Admin manuel giriş']);

        $this->assertSame('cash_in', $entry['transaction_type']);
        $this->assertDatabaseHas('cash_transactions', ['id' => $entry['id'], 'transaction_type' => 'cash_in']);
    }
}
