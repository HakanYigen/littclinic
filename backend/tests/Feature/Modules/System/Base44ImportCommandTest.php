<?php

namespace Tests\Feature\Modules\System;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Finance\Enums\CashTransactionType;
use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServicePrice;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use Database\Seeders\FinanceDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Base44ImportCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $fixturePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceDefaultsSeeder::class);

        $this->fixturePath = storage_path('app/testing/base44-fixture.json');
        File::ensureDirectoryExists(dirname($this->fixturePath));
        File::put($this->fixturePath, json_encode($this->fixture(), JSON_UNESCAPED_UNICODE));
    }

    protected function tearDown(): void
    {
        File::delete($this->fixturePath);

        parent::tearDown();
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('littclinic:import-base44', ['file' => $this->fixturePath])
            ->assertSuccessful();

        $this->assertSame(0, Patient::query()->count());
        $this->assertSame(0, Service::query()->where('code', 'like', 'B44-%')->count());
        $this->assertSame(0, Appointment::query()->count());
        $this->assertSame(0, CashTransaction::query()->count());
    }

    public function test_imports_all_entities_and_can_run_twice(): void
    {
        $existing = Patient::factory()->create([
            'first_name' => 'AYŞE',
            'last_name' => 'YILMAZ',
            'phone_primary' => '+905321112233',
        ]);

        $this->artisan('littclinic:import-base44', ['file' => $this->fixturePath, '--commit' => true])
            ->assertSuccessful();

        // Personel → kullanıcı (panel hesabı kapalı) + çalışan kaydı
        $employee = Employee::query()->where('employee_no', 'B44-p1')->firstOrFail();
        $this->assertSame('Fizyoterapist', $employee->specialty);
        $this->assertFalse($employee->user->is_active);
        $this->assertSame('#3B82F6', $employee->user->display_color);

        $secondEmployee = Employee::query()->where('employee_no', 'B44-p2')->firstOrFail();
        $this->assertNotSame($employee->user->display_color, $secondEmployee->user->display_color);

        // Hizmetler + fiyatlar
        $free = Service::query()->where('code', 'B44-s1')->firstOrFail();
        $this->assertSame(15, $free->duration_minutes);
        $this->assertSame('0.00', ServicePrice::query()->where('service_id', $free->id)->value('amount'));

        $paid = Service::query()->where('code', 'B44-s2')->firstOrFail();
        $this->assertSame(30, $paid->duration_minutes);
        $this->assertSame('5090.00', ServicePrice::query()->where('service_id', $paid->id)->value('amount'));

        // Hastalar: aynı telefon + ad olan mevcut hasta yeniden oluşturulmaz
        $this->assertSame(2, Patient::query()->count());
        $this->assertSame($existing->id, Patient::query()->where('first_name', 'AYŞE')->value('id'));

        $new = Patient::query()->where('first_name', 'MEHMET')->firstOrFail();
        $this->assertSame('+905324445566', $new->phone_primary);
        $this->assertSame(sprintf('MB-%06d', $new->id), $new->patient_no);
        $this->assertSame('self', PatientContact::query()->where('patient_id', $new->id)->value('relation'));

        // Randevu: eksik hasta atlanır, geçerli kayıt bağlantılarıyla oluşur
        $this->assertSame(1, Appointment::query()->count());
        $appointment = Appointment::query()->firstOrFail();
        $this->assertSame(AppointmentStatus::Completed, $appointment->status);
        $this->assertSame('2026-11-02 14:30:00', $appointment->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-02 14:45:00', $appointment->end_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('appointment_services', ['appointment_id' => $appointment->id, 'service_id' => $free->id]);
        $this->assertDatabaseHas('appointment_employees', ['appointment_id' => $appointment->id, 'employee_id' => $employee->id]);

        // Kasa: gelir → tahsilat, gider → gider; ödeme yöntemi eşlemesi
        $income = CashTransaction::query()
            ->where('transaction_type', CashTransactionType::PatientPayment)
            ->firstOrFail();
        $this->assertSame('in', $income->direction);
        $this->assertSame('6000.00', $income->amount);
        $this->assertSame(PaymentMethod::POS, $income->paymentMethod->code);
        $this->assertFalse($income->affects_physical_cash);

        $expense = CashTransaction::query()
            ->where('transaction_type', CashTransactionType::Expense)
            ->firstOrFail();
        $this->assertSame('out', $expense->direction);
        $this->assertSame(PaymentMethod::CASH, $expense->paymentMethod->code);
        $this->assertTrue($expense->affects_physical_cash);

        // İkinci çalıştırma mükerrer kayıt oluşturmaz
        $this->artisan('littclinic:import-base44', ['file' => $this->fixturePath, '--commit' => true])
            ->assertSuccessful();

        $this->assertSame(2, Patient::query()->count());
        $this->assertSame(2, Service::query()->where('code', 'like', 'B44-%')->count());
        $this->assertSame(1, Appointment::query()->count());
        $this->assertSame(2, CashTransaction::query()->count());
        $this->assertSame(1, User::query()->where('email', 'base44-p1@littclinic.local')->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        return [
            'exportedAt' => '2026-12-14T00:00:00Z',
            'appId' => 'test',
            'entities' => [
                'Personel' => ['count' => 2, 'rows' => [
                    [
                        'id' => 'p1',
                        'ad' => 'Mert',
                        'soyad' => 'Eksilmez',
                        'telefon' => '0 535 590 28 72',
                        'uzmanlik' => 'Fizyoterapist',
                        'renk' => '#3B82F6',
                        'created_date' => '2026-12-05T09:44:12.621000',
                        'updated_date' => '2026-12-05T09:44:12.621000',
                    ],
                    [
                        'id' => 'p2',
                        'ad' => 'Elif',
                        'soyad' => 'Kaya',
                        'telefon' => '0537 391 20 65',
                        'uzmanlik' => 'Fizyoterapist',
                        'renk' => '#3B82F6',
                        'created_date' => '2026-12-05T09:44:12.621000',
                        'updated_date' => '2026-12-05T09:44:12.621000',
                    ],
                ]],
                'Hizmet' => ['count' => 2, 'rows' => [
                    [
                        'id' => 's1',
                        'ad' => 'Lenf/Lip Ödem Kontrol Randevusu',
                        'fiyat' => 'Ücretsiz',
                        'sure' => '15',
                        'aciklama' => '',
                        'personelIds' => ['p1'],
                    ],
                    [
                        'id' => 's2',
                        'ad' => 'Elite Biitest İntolerans',
                        'fiyat' => '5090',
                        'sure' => '',
                        'aciklama' => '440 parametre',
                        'personelIds' => ['p1'],
                    ],
                ]],
                'Hasta' => ['count' => 2, 'rows' => [
                    [
                        'id' => 'h1',
                        'ad' => 'ayşe',
                        'soyad' => 'yılmaz',
                        'telefon' => '0532 111 22 33',
                        'email' => '',
                        'tcKimlik' => '',
                        'notlar' => '',
                        'created_date' => '2026-01-02T10:00:00.000000',
                    ],
                    [
                        'id' => 'h2',
                        'ad' => 'MEHMET',
                        'soyad' => 'KAYA',
                        'telefon' => '05324445566',
                        'email' => 'mehmet@example.test',
                        'tcKimlik' => '12345678901',
                        'notlar' => 'Not var',
                        'created_date' => '2026-03-04T11:00:00.000000',
                    ],
                ]],
                'Randevu' => ['count' => 2, 'rows' => [
                    [
                        'id' => 'r1',
                        'hastaId' => 'h2',
                        'tarih' => '2026-11-02',
                        'saat' => '14:30',
                        'hizmetId' => 's1',
                        'personelId' => 'p1',
                        'durum' => 'tamamlandi',
                        'sikayet' => 'Ağrı',
                        'notlar' => '',
                        'created_date' => '2026-10-30T09:00:00.000000',
                    ],
                    [
                        'id' => 'r2',
                        'hastaId' => 'silinmis-hasta',
                        'tarih' => '2026-11-03',
                        'saat' => '10:00',
                        'hizmetId' => 's1',
                        'personelId' => 'p1',
                        'durum' => 'bekliyor',
                    ],
                ]],
                'KasaIslemi' => ['count' => 2, 'rows' => [
                    [
                        'id' => 'k1',
                        'tip' => 'gelir',
                        'tutar' => 6000,
                        'odemeTipi' => 'kredi_karti',
                        'tarih' => '2026-12-05',
                        'hastaId' => 'h2',
                        'hizmetId' => 's2',
                        'personelId' => '',
                        'notlar' => '',
                    ],
                    [
                        'id' => 'k2',
                        'tip' => 'gider',
                        'tutar' => 250,
                        'odemeTipi' => 'nakit',
                        'tarih' => '2026-12-06',
                        'hastaId' => '',
                        'hizmetId' => '',
                        'personelId' => '',
                        'notlar' => 'Temizlik',
                    ],
                ]],
            ],
        ];
    }
}
