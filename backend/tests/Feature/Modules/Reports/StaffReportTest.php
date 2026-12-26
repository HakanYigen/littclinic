<?php

namespace Tests\Feature\Modules\Reports;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Patients\Models\Patient;
use App\Modules\Services\Models\Service;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Personel profili ve iş yükü raporları kabul testleri:
 * seans/farklı hasta ayrımı, iptal/gelmeyen hariç, gelecek randevu sayılmaz,
 * çok personelli randevu her profile yansır, yetki kapsamı, CSV.
 */
class StaffReportTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['name' => 'Deniz Kaya']);
        $this->employee = Employee::factory()->create(['user_id' => $user->id, 'job_title' => 'Fizyoterapist']);
        $this->service = Service::query()->create(['code' => 'FZT', 'name' => 'Fizyoterapi', 'duration_minutes' => 30]);
    }

    private function appointment(string $status, string $start, string $end, ?Patient $patient = null, string $location = 'center'): Appointment
    {
        $appointment = Appointment::query()->create([
            'patient_id' => ($patient ?? Patient::factory()->create())->id,
            'start_at' => $start,
            'end_at' => $end,
            'status' => $status,
            'location_type' => $location,
        ]);

        $appointment->employees()->sync([$this->employee->id]);
        $appointment->services()->sync([$this->service->id]);

        return $appointment;
    }

    /**
     * İş zaman diliminde (Europe/Istanbul) gün+saat → UTC ISO.
     */
    private function at(int $dayOffset, string $time): string
    {
        return CarbonImmutable::now('Europe/Istanbul')
            ->addDays($dayOffset)
            ->setTimeFromTimeString($time)
            ->utc()
            ->toIso8601String();
    }

    private function today(): string
    {
        return CarbonImmutable::now('Europe/Istanbul')->toDateString();
    }

    private function seedMixedDay(): void
    {
        $patient = Patient::factory()->create();

        // Aynı hasta aynı gün iki seans → 2 seans, 1 farklı hasta
        $this->appointment('completed', $this->at(0, '09:00'), $this->at(0, '09:30'), $patient);
        $this->appointment('completed', $this->at(0, '10:00'), $this->at(0, '10:30'), $patient, 'home');
        $this->appointment('cancelled', $this->at(0, '11:00'), $this->at(0, '11:30'));
        $this->appointment('no_show', $this->at(0, '12:00'), $this->at(0, '12:30'));
        $this->appointment('scheduled', $this->at(1, '14:00'), $this->at(1, '14:30'));
    }

    public function test_summary_counts_sessions_and_distinct_patients_separately(): void
    {
        $this->seedMixedDay();

        $this->actingAsRole('business_admin');

        // Yarınki randevu da aralığa girsin
        $tomorrow = CarbonImmutable::now('Europe/Istanbul')->addDay()->toDateString();

        $data = $this->getJson("/api/v1/reports/staff/{$this->employee->id}?date_to={$tomorrow}")->assertOk()->json('data');

        $this->assertSame(5, $data['summary']['total_appointments']);
        $this->assertSame(2, $data['summary']['completed']);
        $this->assertSame(1, $data['summary']['cancelled']);
        $this->assertSame(1, $data['summary']['no_show']);
        $this->assertSame(1, $data['summary']['upcoming']);

        // 2 seans ama 1 farklı hasta
        $this->assertSame(1, $data['summary']['distinct_patients']);
        $this->assertSame(60, $data['summary']['total_completed_minutes']);
    }

    public function test_daily_rows_and_service_distribution(): void
    {
        $this->seedMixedDay();

        $this->actingAsRole('business_admin');

        $data = $this->getJson("/api/v1/reports/staff/{$this->employee->id}")->assertOk()->json('data');

        $todayRow = collect($data['daily'])->firstWhere('date', $this->today());

        $this->assertSame(4, $todayRow['total']);
        $this->assertSame(2, $todayRow['completed']);
        $this->assertSame(1, $todayRow['distinct_patients']);

        $service = $data['services'][0];
        $this->assertSame('Fizyoterapi', $service['name']);
        $this->assertSame(2, $service['completed_sessions']);
        $this->assertSame(1, $service['center_count']);
        $this->assertSame(1, $service['home_count']);

        // Grafikler tarih filtresine bağlı veri döner
        $this->assertNotEmpty($data['charts']['daily_completed']);
        $this->assertSame(['center' => 1, 'home' => 1], $data['charts']['location_split']);
    }

    public function test_multi_employee_appointment_appears_in_each_profile_but_clinic_counts_once(): void
    {
        $other = Employee::factory()->create();

        $appointment = $this->appointment('completed', $this->at(0, '09:00'), $this->at(0, '09:30'));
        $appointment->employees()->sync([$this->employee->id, $other->id]);

        $this->actingAsRole('business_admin');

        $this->getJson("/api/v1/reports/staff/{$this->employee->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.completed', 1);

        $this->getJson("/api/v1/reports/staff/{$other->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.completed', 1);

        // Klinik toplamda aynı randevu bir kez
        $this->getJson("/api/v1/reports/staff/{$this->employee->id}")
            ->assertJsonPath('clinic.completed', 1);
    }

    public function test_access_scope_is_enforced(): void
    {
        $staff = $this->actingAsRole('staff');
        // staff kullanıcısına personel kaydı bağla
        $ownEmployee = Employee::factory()->create(['user_id' => $staff->id]);

        $other = Employee::factory()->create();

        // Kendi profili açılır, başkası 403
        $this->getJson("/api/v1/reports/staff/{$ownEmployee->id}")->assertOk();
        $this->getJson("/api/v1/reports/staff/{$other->id}")->assertForbidden();

        // Yönetici hepsini görür
        $this->actingAsRole('business_admin');
        $this->getJson("/api/v1/reports/staff/{$other->id}")->assertOk();
    }

    public function test_daily_detail_lists_appointments(): void
    {
        $this->seedMixedDay();

        $this->actingAsRole('business_admin');

        $this->getJson("/api/v1/reports/staff/{$this->employee->id}/daily/".$this->today())
            ->assertOk()
            ->assertJsonCount(4, 'data.appointments')
            ->assertJsonStructure(['data' => ['appointments' => [['id', 'time', 'status', 'patient', 'services', 'other_employees']]]]);
    }

    public function test_csv_export_and_permission(): void
    {
        $this->seedMixedDay();

        $this->actingAsRole('staff');
        $this->get("/api/v1/reports/staff/{$this->employee->id}/export")->assertForbidden();

        $this->actingAsRole('business_admin');
        $response = $this->get("/api/v1/reports/staff/{$this->employee->id}/export")->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Personel;Tarih', $csv);
        $this->assertStringContainsString('Deniz Kaya', $csv);

        $this->assertDatabaseHas('audit_logs', ['action' => 'reports.staff.export']);
    }

    public function test_profile_update_and_photo_upload(): void
    {
        Storage::fake('public');

        $this->actingAsRole('staff');
        $this->patchJson("/api/v1/reports/staff/{$this->employee->id}/profile", ['job_title' => 'X'])->assertForbidden();

        $this->actingAsRole('business_admin');

        $this->patchJson("/api/v1/reports/staff/{$this->employee->id}/profile", [
            'name' => 'Deniz Yeni',
            'job_title' => 'Uzman Fizyoterapist',
            'work_days' => [1, 2, 3, 4, 5],
            'work_start' => '09:00',
            'work_end' => '17:00',
        ])->assertOk();

        $employee = $this->employee->fresh();
        $this->assertSame('Uzman Fizyoterapist', $employee->job_title);
        $this->assertSame('Deniz Yeni', $employee->user->name);

        $this->post("/api/v1/reports/staff/{$this->employee->id}/photo", [
            'photo' => UploadedFile::fake()->image('avatar.jpg'),
        ])->assertOk();

        $this->assertNotNull($this->employee->user->fresh()->avatar_path);
    }

    public function test_staff_photo_upload_returns_host_relative_url_and_replaces_old_file(): void
    {
        Storage::fake('public');
        $this->actingAsRole('business_admin');

        $first = $this->post("/api/v1/reports/staff/{$this->employee->id}/photo", [
            'photo' => UploadedFile::fake()->image('avatar.jpg'),
        ])->assertOk();

        $firstUrl = $first->json('data.avatar_url');
        $firstPath = $this->employee->user->fresh()->avatar_path;

        // Yerel ortamda (localhost APP_URL) adres yol-göreli dönmeli; aksi halde
        // farklı porttan açılan panelde fotoğraf kırık olur.
        $this->assertStringStartsWith('/storage/staff/', $firstUrl);
        Storage::disk('public')->assertExists($firstPath);

        $this->getJson("/api/v1/reports/staff/{$this->employee->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.avatar_url', $firstUrl);

        $this->getJson('/api/v1/reports/staff')
            ->assertOk()
            ->assertJsonPath('data.0.avatar_url', $firstUrl);

        // Yeni fotoğraf yüklenince eski dosya silinir
        $second = $this->post("/api/v1/reports/staff/{$this->employee->id}/photo", [
            'photo' => UploadedFile::fake()->image('avatar2.png'),
        ])->assertOk();

        $secondPath = $this->employee->user->fresh()->avatar_path;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
        $this->assertStringStartsWith('/storage/staff/', $second->json('data.avatar_url'));
    }
}
