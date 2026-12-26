<?php

namespace Tests\Feature\Modules\Patients;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Services\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hasta listesi hizmet grupları: hizmet bazlı hasta sayıları ve
 * service_id filtresiyle o hizmeti almış hastaların listelenmesi.
 */
class PatientServiceGroupTest extends TestCase
{
    use RefreshDatabase;

    private function service(string $code, string $name): Service
    {
        return Service::query()->create([
            'code' => $code,
            'name' => $name,
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
    }

    private function appointment(Patient $patient): Appointment
    {
        return Appointment::query()->create([
            'patient_id' => $patient->id,
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addMinutes(30),
            'status' => 'scheduled',
            'location_type' => 'center',
        ]);
    }

    public function test_service_groups_list_distinct_patient_counts_ordered_by_count(): void
    {
        $this->actingAsRole('reception');

        $ear = $this->service('KULAK', 'Kulak Temizleme ve Kontrol');
        $lab = $this->service('LAB', 'Laboratuvar Hizmetleri');

        $a = Patient::factory()->create();
        $b = Patient::factory()->create();
        $c = Patient::factory()->create();

        // a: kulak (2 randevu) + lab; b: kulak; c: yalnızca lab
        $this->appointment($a)->services()->attach($ear->id);
        $this->appointment($a)->services()->attach($ear->id);
        $this->appointment($a)->services()->attach($lab->id);
        $this->appointment($b)->services()->attach($ear->id);
        $this->appointment($c)->services()->attach($lab->id);

        $groups = collect($this->getJson('/api/v1/patients/service-groups')->assertOk()->json('data'));

        $this->assertCount(2, $groups);
        $this->assertSame('Kulak Temizleme ve Kontrol', $groups[0]['name']);
        $this->assertSame($ear->id, $groups[0]['service_id']);
        $this->assertSame(2, $groups[0]['patient_count']);
        $this->assertSame('Laboratuvar Hizmetleri', $groups[1]['name']);
        $this->assertSame(2, $groups[1]['patient_count']);
    }

    public function test_service_id_filter_returns_only_patients_with_that_service(): void
    {
        $this->actingAsRole('reception');

        $ear = $this->service('KULAK', 'Kulak Temizleme ve Kontrol');
        $lab = $this->service('LAB', 'Laboratuvar Hizmetleri');

        $a = Patient::factory()->create(['first_name' => 'Ayşe']);
        $b = Patient::factory()->create(['first_name' => 'Mert']);
        $c = Patient::factory()->create(['first_name' => 'Cem']);

        $this->appointment($a)->services()->attach($ear->id);
        $this->appointment($b)->services()->attach($ear->id);
        $this->appointment($b)->services()->attach($lab->id);
        $this->appointment($c)->services()->attach($lab->id);

        $earList = $this->getJson("/api/v1/patients?service_id={$ear->id}")
            ->assertOk()
            ->json();

        $this->assertSame(2, $earList['meta']['total']);
        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            array_column($earList['data'], 'id'),
        );

        // Arama ve durum filtresiyle birlikte çalışır
        $this->getJson("/api/v1/patients?service_id={$ear->id}&q=ayşe")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $a->id);

        // Hizmeti olmayan bir id boş liste döner
        $this->getJson('/api/v1/patients?service_id=999999')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_service_groups_requires_patient_view_permission(): void
    {
        $this->actingAsRole('content_manager');

        $this->getJson('/api/v1/patients/service-groups')->assertForbidden();
    }
}
