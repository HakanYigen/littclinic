<?php

namespace App\Modules\System\Console;

use App\Modules\Appointments\Enums\AppointmentStatus;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Finance\Enums\CashTransactionType;
use App\Modules\Finance\Models\CashRegister;
use App\Modules\Finance\Models\CashTransaction;
use App\Modules\Finance\Models\PaymentMethod;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceCategory;
use App\Modules\Services\Models\ServicePrice;
use App\Modules\Users\Models\Employee;
use App\Modules\Users\Models\User;
use App\Shared\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Eski Base44 uygulamasının JSON dışa aktarımını LittClinic'e aktarır.
 *
 * - Varsayılan olarak DENEME modunda çalışır: tüm yazmalar geri alınır.
 * - `--commit` ile gerçekten yazar.
 * - `import_source_maps` tablosu sayesinde tekrar çalıştırılabilir; aynı
 *   kaynak kayıt ikinci kez eklenmez.
 */
class Base44ImportCommand extends Command
{
    protected $signature = 'littclinic:import-base44
        {file? : Base44 JSON dışa aktarım dosyası}
        {--commit : Değişiklikleri veritabanına yaz (varsayılan: deneme)}
        {--only=* : Yalnızca bu adımlar: personel, hizmet, hasta, randevu, kasa}';

    protected $description = 'Base44 dışa aktarımını (personel, hizmet, hasta, randevu, kasa) aktarır.';

    private const SOURCE = 'base44';

    /** @var array<string, array<string, int>> */
    private array $stats = [];

    /** @var array<string, array<string, int>> entity => [kaynak id => hedef id] */
    private array $maps = [];

    /** @var array<string, int> */
    private array $serviceDurations = [];

    /** @var array<string, int> telefon|ad => hasta id */
    private array $patientIndex = [];

    public function handle(): int
    {
        $path = $this->argument('file')
            ?? storage_path('app/imports/base44-export.json');

        if (! File::exists($path)) {
            $this->error('Dışa aktarım dosyası bulunamadı: '.$path);

            return self::FAILURE;
        }

        $dump = json_decode(File::get($path), true);

        if (! is_array($dump) || ! isset($dump['entities'])) {
            $this->error('Dosya beklenen Base44 dışa aktarım biçiminde değil.');

            return self::FAILURE;
        }

        $steps = [
            'personel' => fn () => $this->importPersonel($dump['entities']['Personel']['rows'] ?? []),
            'hizmet' => fn () => $this->importHizmet($dump['entities']['Hizmet']['rows'] ?? []),
            'hasta' => fn () => $this->importHasta($dump['entities']['Hasta']['rows'] ?? []),
            'randevu' => fn () => $this->importRandevu($dump['entities']['Randevu']['rows'] ?? []),
            'kasa' => fn () => $this->importKasa($dump['entities']['KasaIslemi']['rows'] ?? []),
        ];

        $only = (array) $this->option('only');
        $only = array_values(array_filter(array_map('trim', $only)));

        if ($only !== []) {
            $unknown = array_diff($only, array_keys($steps));

            if ($unknown !== []) {
                $this->error('Bilinmeyen adım: '.implode(', ', $unknown));

                return self::FAILURE;
            }

            $steps = array_intersect_key($steps, array_flip($only));
        }

        $commit = (bool) $this->option('commit');

        $this->loadMaps();
        $this->loadPatientIndex();

        if (! $commit) {
            $this->warn('DENEME modu: değişiklikler sonunda geri alınacak. Yazmak için --commit kullanın.');
            DB::beginTransaction();
        }

        try {
            foreach ($steps as $name => $step) {
                $this->line('→ '.ucfirst($name).' aktarılıyor…');
                $step();
            }

            if ($commit) {
                $this->info('Aktarım tamamlandı ve kaydedildi.');
            } else {
                DB::rollBack();
                $this->info('Deneme tamamlandı; hiçbir kayıt yazılmadı.');
            }
        } catch (\Throwable $e) {
            if (! $commit) {
                DB::rollBack();
            }

            $this->error('Aktarım durdu: '.$e->getMessage());

            throw $e;
        }

        $this->renderSummary();

        return self::SUCCESS;
    }

    // ---------------------------------------------------------------- adımlar

    private function importPersonel(array $rows): void
    {
        foreach ($rows as $row) {
            $sid = (string) ($row['id'] ?? '');

            if ($sid === '') {
                $this->bump('personel', 'kimliksiz atlandı');

                continue;
            }

            if ($this->mapped('personel', $sid) !== null) {
                $this->bump('personel', 'zaten aktarılmış');

                continue;
            }

            $name = $this->cleanName(($row['ad'] ?? '').' '.($row['soyad'] ?? ''));

            if ($name === '') {
                $this->bump('personel', 'adsız atlandı');

                continue;
            }

            $email = 'base44-'.$sid.'@littclinic.local';

            // Aynı renk başka bir personelde kullanılıyorsa boş bırakılır;
            // model yeni ve benzersiz bir palet rengi atar.
            $color = $this->cleanColor($row['renk'] ?? null);

            if ($color !== null && User::query()->whereRaw('LOWER(display_color) = ?', [mb_strtolower($color)])->exists()) {
                $color = null;
                $this->bump('personel', 'renk çakışması, yeni renk atandı');
            }

            $user = User::query()->firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => bcrypt(Str::random(32)),
                    'phone' => $this->normalizePhone($row['telefon'] ?? null),
                    'display_color' => $color,
                    'is_active' => false,
                ],
            );

            $employeeNo = 'B44-'.$sid;

            $employee = Employee::query()->firstOrCreate(
                ['employee_no' => $employeeNo],
                [
                    'user_id' => $user->id,
                    'job_title' => $this->cleanText($row['uzmanlik'] ?? null),
                    'specialty' => $this->cleanText($row['uzmanlik'] ?? null),
                    'hire_date' => $this->dateOrNull($row['created_date'] ?? null),
                    'employment_status' => Employee::STATUS_ACTIVE,
                    'is_active' => true,
                ],
            );

            $this->remember('personel', $sid, $employee->id);
            $this->bump('personel', 'oluşturuldu');
        }
    }

    private function importHizmet(array $rows): void
    {
        $category = ServiceCategory::query()->firstOrCreate(
            ['slug' => 'eski-sistem-hizmetleri'],
            ['name' => 'Eski Sistemden Aktarılan Hizmetler', 'is_active' => true, 'sort_order' => 99],
        );

        $existingByName = Service::query()
            ->get(['id', 'name'])
            ->mapWithKeys(fn (Service $service) => [$this->nameKey($service->name) => $service->id])
            ->all();

        foreach ($rows as $row) {
            $sid = (string) ($row['id'] ?? '');

            if ($sid === '') {
                $this->bump('hizmet', 'kimliksiz atlandı');

                continue;
            }

            if ($this->mapped('hizmet', $sid) !== null) {
                $this->bump('hizmet', 'zaten aktarılmış');

                continue;
            }

            $name = $this->cleanName($row['ad'] ?? '');

            if ($name === '') {
                $this->bump('hizmet', 'adsız atlandı');

                continue;
            }

            $key = $this->nameKey($name);

            if (isset($existingByName[$key])) {
                $service = Service::query()->find($existingByName[$key]);
                $this->remember('hizmet', $sid, $service->id);
                $this->bump('hizmet', 'aynı adlı hizmetle eşleşti');

                continue;
            }

            $rawPrice = $this->cleanText($row['fiyat'] ?? null);
            $amount = $this->parsePrice($rawPrice);

            $description = $this->cleanText($row['aciklama'] ?? null) ?? '';

            if ($rawPrice !== null && $amount === null) {
                $description = trim($description."\nEski sistemdeki fiyat bilgisi: ".$rawPrice);
            }

            $service = Service::query()->create([
                'category_id' => $category->id,
                'code' => 'B44-'.$sid,
                'slug' => $this->uniqueSlug($name),
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'duration_minutes' => $this->parseDuration($row['sure'] ?? null),
                'is_bookable' => true,
                'is_lab_related' => false,
                'is_active' => true,
            ]);

            if ($amount !== null) {
                ServicePrice::query()->create([
                    'service_id' => $service->id,
                    'amount' => $amount,
                    'currency' => 'TRY',
                    'is_active' => true,
                ]);
            }

            $this->remember('hizmet', $sid, $service->id);
            $this->bump('hizmet', 'oluşturuldu');
        }
    }

    private function importHasta(array $rows): void
    {
        foreach ($rows as $row) {
            $sid = (string) ($row['id'] ?? '');

            if ($sid === '') {
                $this->bump('hasta', 'kimliksiz atlandı');

                continue;
            }

            if ($this->mapped('hasta', $sid) !== null) {
                $this->bump('hasta', 'zaten aktarılmış');

                continue;
            }

            $first = $this->cleanName($row['ad'] ?? '');
            $last = $this->cleanName($row['soyad'] ?? '');

            if ($first === '' && $last === '') {
                $this->bump('hasta', 'adsız atlandı');

                continue;
            }

            if ($first === '') {
                [$first, $last] = [$last, ''];
            }

            $phone = $this->normalizePhone($row['telefon'] ?? null);
            $key = $this->patientKey($phone, $first.' '.$last);

            if ($key !== null && isset($this->patientIndex[$key])) {
                $this->remember('hasta', $sid, $this->patientIndex[$key]);
                $this->bump('hasta', 'mevcut hastayla eşleşti');

                continue;
            }

            $notes = $this->cleanText($row['notlar'] ?? null);
            $tc = $this->cleanText($row['tcKimlik'] ?? null);

            if ($tc !== null) {
                $notes = trim(($notes ?? '')."\nTC Kimlik: ".$tc);
            }

            $patient = Patient::query()->create([
                'first_name' => $first,
                'last_name' => $last,
                'phone_primary' => $phone,
                'email' => $this->cleanText($row['email'] ?? null),
                'notes' => $notes,
                'status' => Patient::STATUS_ACTIVE,
            ]);

            $patient->forceFill([
                'patient_no' => sprintf('MB-%06d', $patient->id),
                'created_at' => $this->dateTimeOrNow($row['created_date'] ?? null),
                'updated_at' => $this->dateTimeOrNow($row['updated_date'] ?? null),
            ])->save();

            if ($phone !== null) {
                PatientContact::query()->create([
                    'patient_id' => $patient->id,
                    'relation' => 'self',
                    'name' => $patient->full_name,
                    'phone' => $phone,
                    'email' => $this->cleanText($row['email'] ?? null),
                    'sms_consent' => true,
                    'whatsapp_consent' => true,
                    'consent_source' => self::SOURCE,
                    'is_active' => true,
                    'is_primary' => 1,
                ]);
            }

            if ($key !== null) {
                $this->patientIndex[$key] = $patient->id;
            }

            $this->remember('hasta', $sid, $patient->id);
            $this->bump('hasta', 'oluşturuldu');
        }
    }

    private function importRandevu(array $rows): void
    {
        // Hizmet adımı aynı çalıştırmada yeni hizmet eklemiş olabilir.
        $this->loadServiceDurations();

        $statusMap = [
            'bekliyor' => AppointmentStatus::Scheduled,
            'onaylandi' => AppointmentStatus::Confirmed,
            'tamamlandi' => AppointmentStatus::Completed,
            'iptal' => AppointmentStatus::Cancelled,
        ];

        foreach ($rows as $row) {
            $sid = (string) ($row['id'] ?? '');

            if ($sid === '') {
                $this->bump('randevu', 'kimliksiz atlandı');

                continue;
            }

            if ($this->mapped('randevu', $sid) !== null) {
                $this->bump('randevu', 'zaten aktarılmış');

                continue;
            }

            $patientId = $this->mapped('hasta', (string) ($row['hastaId'] ?? ''));

            if ($patientId === null) {
                $this->bump('randevu', 'hasta bulunamadı');

                continue;
            }

            $start = $this->parseStart($row['tarih'] ?? null, $row['saat'] ?? null);

            if ($start === null) {
                $this->bump('randevu', 'tarih geçersiz');

                continue;
            }

            $serviceId = $this->mapped('hizmet', (string) ($row['hizmetId'] ?? ''));
            $duration = $serviceId !== null
                ? ($this->serviceDurations[$serviceId] ?? 30)
                : 30;

            $notes = [];

            if (($sikayet = $this->cleanText($row['sikayet'] ?? null)) !== null) {
                $notes[] = 'Şikayet: '.$sikayet;
            }

            if (($not = $this->cleanText($row['notlar'] ?? null)) !== null) {
                $notes[] = $not;
            }

            $status = $statusMap[mb_strtolower((string) ($row['durum'] ?? ''))] ?? AppointmentStatus::Scheduled;

            $appointment = Appointment::query()->create([
                'patient_id' => $patientId,
                'start_at' => $start,
                'end_at' => $start->addMinutes($duration),
                'status' => $status,
                'location_type' => 'center',
                'transport_required' => false,
                'notes' => $notes !== [] ? implode("\n", $notes) : null,
            ]);

            $appointment->forceFill([
                'created_at' => $this->dateTimeOrNow($row['created_date'] ?? null),
                'updated_at' => $this->dateTimeOrNow($row['updated_date'] ?? null),
            ])->save();

            if ($serviceId !== null) {
                DB::table('appointment_services')->insertOrIgnore([
                    'appointment_id' => $appointment->id,
                    'service_id' => $serviceId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $employeeId = $this->mapped('personel', (string) ($row['personelId'] ?? ''));

            if ($employeeId !== null) {
                DB::table('appointment_employees')->insertOrIgnore([
                    'appointment_id' => $appointment->id,
                    'employee_id' => $employeeId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $this->bump('randevu', 'personel bağlantısı yok');
            }

            $this->remember('randevu', $sid, $appointment->id);
            $this->bump('randevu', 'oluşturuldu');
        }
    }

    private function importKasa(array $rows): void
    {
        $register = CashRegister::query()->where('is_active', true)->orderBy('id')->first();

        if ($register === null) {
            throw new \RuntimeException('Aktif kasa bulunamadı; önce kasa kaydı oluşturun.');
        }

        $methods = PaymentMethod::query()->get()->keyBy('code');

        $methodMap = [
            'nakit' => 'cash',
            'kredi_karti' => 'pos',
            'havale' => 'transfer',
            'diger' => 'other',
        ];

        foreach ($rows as $row) {
            $sid = (string) ($row['id'] ?? '');

            if ($sid === '') {
                $this->bump('kasa', 'kimliksiz atlandı');

                continue;
            }

            if ($this->mapped('kasa', $sid) !== null) {
                $this->bump('kasa', 'zaten aktarılmış');

                continue;
            }

            $amount = round((float) ($row['tutar'] ?? 0), 2);

            if ($amount <= 0) {
                $this->bump('kasa', 'tutar geçersiz, atlandı');

                continue;
            }

            $type = mb_strtolower((string) ($row['tip'] ?? ''));

            if ($type !== 'gelir' && $type !== 'gider') {
                $this->bump('kasa', 'işlem tipi bilinmiyor');

                continue;
            }

            $method = $methods[$methodMap[mb_strtolower((string) ($row['odemeTipi'] ?? ''))] ?? 'other'] ?? null;

            $patientId = $this->mapped('hasta', (string) ($row['hastaId'] ?? ''));
            $service = $this->mapped('hizmet', (string) ($row['hizmetId'] ?? '')) !== null
                ? Service::query()->find($this->mapped('hizmet', (string) $row['hizmetId']))
                : null;

            $occurred = $this->parseStart($row['tarih'] ?? null, '12:00') ?? now();

            $description = $type === 'gelir'
                ? trim('Geçmiş tahsilat (Base44 aktarımı)'.($service ? ' · '.$service->name : ''))
                : 'Geçmiş gider (Base44 aktarımı)';

            $transaction = CashTransaction::query()->create([
                'cash_register_id' => $register->id,
                'transaction_type' => $type === 'gelir'
                    ? CashTransactionType::PatientPayment
                    : CashTransactionType::Expense,
                'direction' => $type === 'gelir' ? 'in' : 'out',
                'amount' => $amount,
                'payment_method_id' => $method?->id,
                'affects_physical_cash' => $method?->affects_physical_cash ?? false,
                'reference_type' => $patientId !== null ? (new Patient)->getMorphClass() : null,
                'reference_id' => $patientId,
                'description' => Str::limit($description, 240),
                'actor_display_name' => 'Base44 Aktarımı',
                'occurred_at' => $occurred,
                'notes' => $this->cleanText($row['notlar'] ?? null),
            ]);

            $transaction->forceFill(['created_at' => $occurred])->save();

            $this->remember('kasa', $sid, $transaction->id);
            $this->bump('kasa', 'oluşturuldu');
        }
    }

    // ---------------------------------------------------------------- yardımcı

    private function loadMaps(): void
    {
        $rows = DB::table('import_source_maps')
            ->where('source', self::SOURCE)
            ->get(['entity', 'source_id', 'target_id']);

        foreach ($rows as $row) {
            $this->maps[$row->entity][(string) $row->source_id] = (int) $row->target_id;
        }
    }

    private function mapped(string $entity, string $sourceId): ?int
    {
        if ($sourceId === '') {
            return null;
        }

        return $this->maps[$entity][$sourceId] ?? null;
    }

    private function remember(string $entity, string $sourceId, int $targetId): void
    {
        DB::table('import_source_maps')->updateOrInsert(
            ['source' => self::SOURCE, 'entity' => $entity, 'source_id' => $sourceId],
            ['target_id' => $targetId, 'updated_at' => now(), 'created_at' => now()],
        );

        $this->maps[$entity][$sourceId] = $targetId;
    }

    private function loadServiceDurations(): void
    {
        $this->serviceDurations = Service::query()
            ->pluck('duration_minutes', 'id')
            ->map(fn ($minutes) => (int) $minutes)
            ->all();
    }

    private function loadPatientIndex(): void
    {
        Patient::query()
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'phone_primary'])
            ->each(function (Patient $patient): void {
                $key = $this->patientKey($patient->phone_primary, $patient->full_name);

                if ($key !== null && ! isset($this->patientIndex[$key])) {
                    $this->patientIndex[$key] = $patient->id;
                }
            });
    }

    private function patientKey(?string $phone, string $name): ?string
    {
        if ($phone === null) {
            return null;
        }

        return $phone.'|'.$this->nameKey($name);
    }

    private function nameKey(string $name): string
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)) ?? '', 'UTF-8');

        // Türkçe karakter farkları (I/ı/İ/i, Ş/ş, Ğ/ğ…) eşleşmeyi bozmasın.
        return Str::ascii($normalized);
    }

    private function cleanName(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }

    private function cleanText(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function cleanColor(?string $value): ?string
    {
        $color = trim((string) $value);

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : null;
    }

    private function normalizePhone(?string $value): ?string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        try {
            return PhoneNormalizer::normalize($raw);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function parseDuration(?string $value): int
    {
        $minutes = (int) preg_replace('/\D+/', '', (string) $value);

        return $minutes >= 5 && $minutes <= 480 ? $minutes : 30;
    }

    private function parsePrice(?string $raw): ?float
    {
        if ($raw === null) {
            return null;
        }

        $lower = mb_strtolower($raw);

        if (str_contains($lower, 'ücretsiz') || str_contains($lower, 'ucretsiz')) {
            return 0.0;
        }

        if (preg_match('/(\d[\d.,]*)/', $raw, $matches) !== 1) {
            return null;
        }

        $number = rtrim($matches[1], '.,');

        if (str_contains($number, '.') && str_contains($number, ',')) {
            $number = str_replace(['.', ','], ['', '.'], $number);
        } elseif (str_contains($number, ',')) {
            $number = str_replace(',', '.', $number);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $number) === 1) {
            $number = str_replace('.', '', $number);
        }

        return is_numeric($number) ? (float) $number : null;
    }

    private function parseStart(?string $date, ?string $time): ?CarbonImmutable
    {
        if ($date === null || $date === '') {
            return null;
        }

        try {
            $start = CarbonImmutable::createFromFormat('Y-m-d', substr($date, 0, 10));
        } catch (\Throwable) {
            return null;
        }

        if ($start === false) {
            return null;
        }

        $hours = 9;
        $minutes = 0;

        if ($time !== null && preg_match('/^(\d{1,2}):(\d{2})/', $time, $matches) === 1) {
            $hours = (int) $matches[1];
            $minutes = (int) $matches[2];
        }

        if ($hours > 23 || $minutes > 59) {
            $hours = 9;
            $minutes = 0;
        }

        return $start->setTime($hours, $minutes);
    }

    private function dateOrNull(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function dateTimeOrNow(?string $value): CarbonImmutable
    {
        if ($value !== null && $value !== '') {
            try {
                return CarbonImmutable::parse($value);
            } catch (\Throwable) {
                // geçersiz tarih → şimdi
            }
        }

        return CarbonImmutable::now();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'hizmet';
        $slug = $base;
        $i = 1;

        while (Service::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function bump(string $entity, string $outcome): void
    {
        $this->stats[$entity][$outcome] = ($this->stats[$entity][$outcome] ?? 0) + 1;
    }

    private function renderSummary(): void
    {
        $table = [];

        foreach ($this->stats as $entity => $outcomes) {
            foreach ($outcomes as $outcome => $count) {
                $table[] = [ucfirst($entity), $outcome, $count];
            }
        }

        $this->newLine();
        $this->table(['Adım', 'Sonuç', 'Adet'], $table);
    }
}
