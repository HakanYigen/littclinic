<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Driver;
use App\Modules\Appointments\Models\TransportAssignment;
use App\Modules\Appointments\Models\Vehicle;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use App\Shared\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EK MODÜL kabul testleri 5–8: sürücü/araç çakışması, bekleme modeli,
 * bırak-ayrıl modeli, merkez randevularının sürücüyü bloke etmemesi.
 * Not: şartnamedeki örneklerde seans 60 dakikadır (14:00–15:00); bu test
 * sınıfında hizmet verilmeyen randevuların varsayılan süresi 60 dk yapılır.
 */
class TransportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('appointments.default_duration_minutes', 60);
    }

    private function iso(int $dayOffset, int $hour, int $minute = 0): string
    {
        return now()->addDays($dayOffset)->setTime($hour, $minute)->toIso8601String();
    }

    /**
     * Örnek senaryo: 13:30 alış + 30 dk yol + 14:00–15:00 hizmet + 30 dk
     * dönüş → sürücü 15:30'a kadar meşgul. 15:00'te yeni görev → ÇAKIŞMA.
     */
    public function test_driver_return_time_is_included_in_availability(): void
    {
        $employee = Employee::factory()->create();
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $this->iso(1, 13, 30),
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => true,
                'return_minutes' => 30,
            ],
        ])->assertCreated();

        // Aynı sürücüye 15:00 alışlı ikinci görev (dönüş aralığı 15:00–15:30)
        $otherEmployee = Employee::factory()->create();

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 15, 30),
            'employee_ids' => [$otherEmployee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => Vehicle::factory()->create()->id,
                'pickup_at' => $this->iso(1, 15),
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => false,
            ],
        ])->assertStatus(409)
            ->assertJsonPath('conflicts.0.resource_type', 'driver');
    }

    /** Kabul testi 6: sürücü bekliyorsa seans boyunca bloke edilir. */
    public function test_waiting_driver_is_blocked_during_session(): void
    {
        $employee = Employee::factory()->create();
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $this->iso(1, 13, 30),
                'travel_minutes' => 30,
                'wait_policy' => 'wait',
                'return_required' => false,
            ],
        ])->assertCreated();

        $otherEmployee = Employee::factory()->create();

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 15, 30),
            'employee_ids' => [$otherEmployee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => Vehicle::factory()->create()->id,
                'pickup_at' => $this->iso(1, 14, 30), // seans ortasında alış
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => false,
            ],
        ])->assertStatus(409);
    }

    /** Kabul testi 7: bırak-ayrıl modelde sürücü seans boyunca bloke EDİLMEZ. */
    public function test_drop_off_driver_is_free_during_session(): void
    {
        $employee = Employee::factory()->create();
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $this->iso(1, 13, 30),
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => false,
            ],
        ])->assertCreated();

        $otherEmployee = Employee::factory()->create();

        // 14:00'te personel hastada; sürücü serbest → 14:10 alışlı görev UYGUN
        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14, 40),
            'employee_ids' => [$otherEmployee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => Vehicle::factory()->create()->id,
                'pickup_at' => $this->iso(1, 14, 10),
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => false,
            ],
        ])->assertCreated();
    }

    /** Kabul testi 5 (araç): aynı araç iki çakışan görevde kullanılamaz. */
    public function test_vehicle_conflict_is_detected(): void
    {
        $employee = Employee::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => Driver::factory()->create()->id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $this->iso(1, 13, 30),
                'travel_minutes' => 30,
                'wait_policy' => 'wait',
                'return_required' => false,
            ],
        ])->assertCreated();

        $otherEmployee = Employee::factory()->create();

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$otherEmployee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => Driver::factory()->create()->id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $this->iso(1, 13, 45),
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => false,
            ],
        ])->assertStatus(409)
            ->assertJsonPath('conflicts.0.resource_type', 'vehicle');
    }

    /** Kabul testi 8: merkez randevusu sürücü takvimini BLOKE ETMEZ. */
    public function test_center_appointment_does_not_block_driver(): void
    {
        $employee = Employee::factory()->create();
        $driver = Driver::factory()->create();

        $this->actingAsRole('reception');

        // Merkezde ulaşımsız randevu (sürücü yok)
        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'center',
        ])->assertCreated();

        // Aynı saatte aynı sürücüyle evde hizmet → sürücü serbest, UYGUN
        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [Employee::factory()->create()->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => Vehicle::factory()->create()->id,
                'pickup_at' => $this->iso(1, 13, 30),
                'travel_minutes' => 30,
                'wait_policy' => 'drop_off',
                'return_required' => false,
            ],
        ])->assertCreated();
    }

    /** Ulaşım planı sonradan tamamlanabilir; eksik plan uyarıda kalır. */
    public function test_transport_plan_endpoint_completes_missing_plan(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAsRole('reception');

        $appointment = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(2, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
        ])->assertCreated()->json('data');

        $this->assertNotEmpty($this->getJson("/api/v1/appointments/{$appointment['id']}")->json());

        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->postJson("/api/v1/appointments/{$appointment['id']}/transport", [
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'travel_minutes' => 30,
        ])->assertCreated();

        $this->assertDatabaseHas('transport_assignments', [
            'appointment_id' => $appointment['id'],
            'driver_id' => $driver->id,
        ]);
    }

    public function test_transport_plan_conflict_is_detected(): void
    {
        $employee = Employee::factory()->create();
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAsRole('reception');

        // Mevcut görev: 14:00–15:00 (bekleyen sürücü)
        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicle->id,
                'pickup_at' => $this->iso(1, 13, 30),
                'travel_minutes' => 30,
                'wait_policy' => 'wait',
                'return_required' => false,
            ],
        ])->assertCreated();

        // Plansız evde randevu
        $appointment = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14, 30),
            'employee_ids' => [Employee::factory()->create()->id],
            'location_type' => 'home',
        ])->assertCreated()->json('data');

        // Plan tamamlama çakışıyor → 409
        $this->postJson("/api/v1/appointments/{$appointment['id']}/transport", [
            'driver_id' => $driver->id,
            'vehicle_id' => Vehicle::factory()->create()->id,
            'pickup_at' => $this->iso(1, 14, 30),
            'travel_minutes' => 15,
        ])->assertStatus(409);
    }

    public function test_driver_calendar_lists_assignments(): void
    {
        $this->actingAsRole('reception');

        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $employee = Employee::factory()->create();

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'location_type' => 'home',
            'transport' => [
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicle->id,
                'travel_minutes' => 30,
            ],
        ])->assertCreated();

        $this->assertSame(1, TransportAssignment::query()->count());

        $this->getJson('/api/v1/transport/assignments?driver_id='.$driver->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.driver.id', $driver->id);
    }
}
