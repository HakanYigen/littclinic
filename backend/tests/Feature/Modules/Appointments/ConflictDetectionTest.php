<?php

namespace Tests\Feature\Modules\Appointments;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConflictDetectionTest extends TestCase
{
    use RefreshDatabase;

    private function employee(): Employee
    {
        return Employee::factory()->create();
    }

    private function iso(int $dayOffset, int $hour, int $minute = 0): string
    {
        return now()->addDays($dayOffset)->setTime($hour, $minute)->toIso8601String();
    }

    private function createExisting(array $employeeIds, string $start, string $end, string $status = 'scheduled'): Appointment
    {
        $appointment = Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'start_at' => CarbonImmutable::parse($start)->utc(),
            'end_at' => CarbonImmutable::parse($end)->utc(),
            'status' => $status,
            'location_type' => 'center',
        ]);

        $appointment->employees()->sync($employeeIds);

        return $appointment;
    }

    /** Kabul testi 1: aynı personele aynı saatte iki randevu. */
    public function test_same_time_double_booking_is_detected(): void
    {
        $employee = $this->employee();

        $existing = $this->createExisting([$employee->id], $this->iso(1, 14), $this->iso(1, 15));

        $this->actingAsRole('reception');

        $response = $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
            'service_ids' => [],
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('conflicts.0.resource_type', 'employee')
            ->assertJsonPath('conflicts.0.existing_appointment.id', $existing->id)
            ->assertJsonPath('conflicts.0.existing_appointment.patient_name', $existing->patient->full_name);
    }

    /** Kabul testi 2: bir saatlik randevunun ortasına ekleme. */
    public function test_overlap_in_middle_is_detected(): void
    {
        $employee = $this->employee();

        $this->createExisting([$employee->id], $this->iso(1, 14), $this->iso(1, 15));

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14, 30),
            'employee_ids' => [$employee->id],
        ])->assertStatus(409);
    }

    /** Kabul testi 3: farklı personellere aynı saatte randevu engellenmez. */
    public function test_different_employees_same_time_is_allowed(): void
    {
        $employeeA = $this->employee();
        $employeeB = $this->employee();

        $this->createExisting([$employeeA->id], $this->iso(1, 14), $this->iso(1, 15));

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employeeB->id],
        ])->assertCreated();
    }

    /** Kabul testi 4: iptal edilmiş randevu yeni randevuyu engellemez. */
    public function test_cancelled_appointment_does_not_block(): void
    {
        $employee = $this->employee();

        $this->createExisting([$employee->id], $this->iso(1, 14), $this->iso(1, 15), 'cancelled');

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
        ])->assertCreated();
    }

    /**
     * Kabul testi 10 (seri karşılığı): iki farklı kullanıcı aynı kaynak
     * aralığa aynı anda kayıt yazamaz; backend ikinci istekte çakışmayı
     * tespit edip kaydı reddeder. (Aynı andaki paralel test MySQL
     * ortamında çalıştırılacak; SQLite'ta tek yazar + sıra kontrolü
     * kuralının doğrulanması.)
     */
    public function test_two_users_same_slot_only_one_saved(): void
    {
        $employee = $this->employee();
        $patient = Patient::factory()->create();

        $this->actingAsRole('reception');
        $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
        ])->assertCreated();

        // İkinci kullanıcı (aynı yetki) aynı aralığa kayıt yapmaya çalışır
        $this->actingAsRole('reception');
        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employee->id],
        ])->assertStatus(409);

        $this->assertSame(1, Appointment::query()
            ->whereHas('employees', fn ($q) => $q->where('employees.id', $employee->id))
            ->count());
    }

    /** Çoklu personel: mevcut randevu iki personelli; biriyle çakışma yeterli. */
    public function test_multi_employee_appointment_conflicts_with_each(): void
    {
        $employeeA = $this->employee();
        $employeeB = $this->employee();

        $this->createExisting([$employeeA->id, $employeeB->id], $this->iso(1, 14), $this->iso(1, 15));

        $this->actingAsRole('reception');

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employeeA->id],
        ])->assertStatus(409);

        $this->postJson('/api/v1/appointments', [
            'patient_id' => Patient::factory()->create()->id,
            'starts_at' => $this->iso(1, 14),
            'employee_ids' => [$employeeB->id],
        ])->assertStatus(409);
    }

    /** Randevu süresi değişikliği: taşınan randevu çakışma üretir. */
    public function test_update_moving_into_conflict_is_detected(): void
    {
        $employee = $this->employee();

        $this->createExisting([$employee->id], $this->iso(1, 14), $this->iso(1, 15));
        $movable = $this->createExisting([$employee->id], $this->iso(1, 16), $this->iso(1, 17));

        $this->actingAsRole('reception');

        $this->patchJson("/api/v1/appointments/{$movable->id}", [
            'starts_at' => $this->iso(1, 14, 30),
        ])->assertStatus(409);
    }

    /** Personel değişikliği: randevu başka personele aktarılırken çakışma. */
    public function test_transfer_to_busy_employee_is_detected(): void
    {
        $employeeA = $this->employee();
        $employeeB = $this->employee();

        // A personelinin 14:15–15:30 randevusu var
        $this->createExisting([$employeeA->id], $this->iso(1, 14, 15), $this->iso(1, 15, 30));

        // B personeline ait 14:00–15:00 randevusu A'ya aktarılmak isteniyor
        $appointment = $this->createExisting([$employeeB->id], $this->iso(1, 14), $this->iso(1, 15));

        $this->actingAsRole('reception');

        $this->patchJson("/api/v1/appointments/{$appointment->id}", [
            'employee_ids' => [$employeeA->id],
        ])->assertStatus(409);
    }
}
