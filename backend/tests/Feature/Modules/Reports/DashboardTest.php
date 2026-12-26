<?php

namespace Tests\Feature\Modules\Reports;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Printing\Models\PrinterDevice;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\FinanceDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceDefaultsSeeder::class);
    }

    public function test_staff_dashboard_only_has_permitted_cards(): void
    {
        $staff = $this->actingAsRole('staff');
        Employee::factory()->create(['user_id' => $staff->id]);

        $response = $this->getJson('/api/v1/dashboard')->assertOk();
        $cards = collect($response->json('data.cards'))->pluck('key')->all();
        $actions = collect($response->json('data.actions'))->pluck('key')->all();

        $this->assertContains('appointments_today', $cards);
        $this->assertContains('my_appointments_today', $cards);
        $this->assertContains('my_attendance', $cards);

        // Finans kartları ve aksiyonları yetkisiz kullanıcıya görünmez
        $this->assertNotContains('collections_today', $cards);
        $this->assertNotContains('cash_expected', $cards);
        $this->assertNotContains('queue', $cards);
        $this->assertNotContains('open_balances', $actions);
        $this->assertNotContains('cash_closing_missing', $actions);
    }

    public function test_admin_dashboard_includes_finance_and_system_cards(): void
    {
        $this->actingAsRole('business_admin');

        $cards = collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data.cards'))
            ->pluck('key')
            ->all();

        foreach (['appointments_today', 'collections_today', 'expenses_today', 'cash_expected', 'lab_pending', 'print_queue', 'patient_balance', 'queue'] as $key) {
            $this->assertContains($key, $cards, "Eksik kart: {$key}");
        }
    }

    public function test_appointment_counts_are_real(): void
    {
        $this->actingAsRole('business_admin');

        // İş zaman dilimine göre bugün 10:00 (UTC'ye çevrilerek saklanır)
        $at = fn (int $hour) => CarbonImmutable::now('Europe/Istanbul')->setTime($hour, 0)->utc();

        Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => $at(10),
            'end_at' => $at(10)->addMinutes(30),
            'status' => 'completed',
            'location_type' => 'center',
        ]);

        Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => $at(11),
            'end_at' => $at(11)->addMinutes(30),
            'status' => 'cancelled',
            'location_type' => 'center',
        ]);

        $card = collect($this->getJson('/api/v1/dashboard')->json('data.cards'))->firstWhere('key', 'appointments_today');

        $this->assertSame('2', $card['value']);
        $this->assertSame('1', collect($card['meta'])->firstWhere('label', 'Tamamlandı')['value']);
    }

    public function test_dashboard_does_not_show_failed_print_jobs_action(): void
    {
        $this->actingAsRole('business_admin');

        $device = PrinterDevice::query()->create([
            'name' => 'Zebra TLP 2844',
            'code' => 'zebra-test',
        ]);

        PrintJob::query()->create([
            'printer_device_id' => $device->id,
            'print_type' => 'test',
            'status' => 'failed',
            'payload' => 'N',
            'attempts_count' => 1,
            'last_error' => 'test',
        ]);

        $actions = collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data.actions'))
            ->pluck('key')
            ->all();

        $this->assertNotContains('failed_prints', $actions);
    }

    public function test_dashboard_action_center_lists_overdue_and_pending_appointments(): void
    {
        $this->actingAsRole('business_admin');

        $patient = Patient::factory()->create([
            'first_name' => 'Ayşe',
            'last_name' => 'Yılmaz',
        ]);

        $local = CarbonImmutable::now('Europe/Istanbul');

        Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => $local->subHour()->utc(),
            'end_at' => $local->subMinutes(30)->utc(),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);

        Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => $local->addDay()->utc(),
            'end_at' => $local->addDay()->addMinutes(30)->utc(),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);

        $actions = collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data.actions'))->keyBy('key');

        $this->assertTrue($actions->has('overdue_appointments'));
        $this->assertSame(1, $actions['overdue_appointments']['count']);
        $this->assertSame('Ayşe Yılmaz', $actions['overdue_appointments']['items'][0]['label']);

        $this->assertTrue($actions->has('pending_appointments'));
        $this->assertSame(1, $actions['pending_appointments']['count']);
    }

    public function test_dashboard_lists_next_patients_for_today(): void
    {
        $this->actingAsRole('business_admin');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', 'Europe/Istanbul'));

        $patient = Patient::factory()->create([
            'first_name' => 'Sare',
            'last_name' => 'Uslu',
            'patient_no' => 'MB-009999',
        ]);

        $local = CarbonImmutable::now('Europe/Istanbul');

        $staffUser = User::factory()->create([
            'name' => 'Mert Eksilmez',
            'display_color' => '#3B82F6',
        ]);
        $employee = Employee::factory()->create(['user_id' => $staffUser->id]);

        $upcoming = Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => $local->setTime(14, 0)->utc(),
            'end_at' => $local->setTime(14, 30)->utc(),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);
        $upcoming->employees()->attach($employee->id);

        Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => $local->setTime(9, 0)->utc(),
            'end_at' => $local->setTime(9, 30)->utc(),
            'status' => 'completed',
            'location_type' => 'center',
        ]);

        $next = $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->json('data.next_patients');

        $this->assertCount(1, $next);
        $this->assertSame('14:00', $next[0]['time']);
        $this->assertSame('Sare Uslu', $next[0]['patient']);
        $this->assertSame('MB-009999', $next[0]['patient_no']);
        $this->assertSame($patient->id, $next[0]['patient_id']);
        $this->assertSame('Mert Eksilmez', $next[0]['employee']);
        $this->assertSame('#3B82F6', $next[0]['employee_color']);
    }

    public function test_queue_status_requires_settings_permission(): void
    {
        $this->actingAsRole('staff');
        $this->getJson('/api/v1/system/queue-status')->assertForbidden();

        $this->actingAsRole('business_admin');
        $this->getJson('/api/v1/system/queue-status')
            ->assertOk()
            ->assertJsonStructure(['data' => ['pending_jobs', 'failed_jobs', 'queue_connection', 'app' => ['laravel', 'php', 'environment']]]);
    }

    public function test_api_is_rate_limited(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        // Limit 120/dk: ilk 120 istek geçer, sonraki 429.
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/me')->assertOk();
        }

        $this->getJson('/api/v1/me')->assertTooManyRequests();
    }
}
