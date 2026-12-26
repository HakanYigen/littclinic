<?php

namespace App\Modules\Patients\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Finance\Models\PatientInvoice;
use App\Modules\Finance\Models\PatientPayment;
use App\Modules\Laboratory\Models\LabOrder;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use App\Shared\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Hasta oluşturma/güncelleme/arşivleme, işlem kısıtı ve kalıcı silme kuralları.
 * Kayıt normalde arşivlenir; yalnızca operasyonel/finans kaydı olmayan
 * hastalar kalıcı olarak silinebilir.
 */
class PatientService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly PatientContactService $contacts,
    ) {}

    /**
     * @return array{patient: Patient, duplicate_of: ?Patient}
     */
    public function create(array $data, ?User $actor = null): array
    {
        $normalizedPhone = isset($data['phone']) && $data['phone'] !== null
            ? PhoneNormalizer::normalize((string) $data['phone'])
            : null;

        // Mükerrer uyarısı: aynı normalize numaraya sahip aktif hasta var mı?
        // Otomatik birleştirme YAPILMAZ; yalnızca uyarı döner.
        $duplicate = $normalizedPhone !== null
            ? $this->findActiveByPhone($normalizedPhone)
            : null;

        $patient = DB::transaction(function () use ($data, $actor, $normalizedPhone): Patient {
            $patient = Patient::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => $data['gender'] ?? null,
                'phone_primary' => $normalizedPhone,
                'email' => $data['email'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => Patient::STATUS_ACTIVE,
                'created_by' => $actor?->id,
            ]);

            $patient->forceFill(['patient_no' => sprintf('MB-%06d', $patient->id)])->save();

            if ($normalizedPhone !== null) {
                $this->contacts->add($patient, [
                    'relation' => 'self',
                    'name' => $patient->full_name,
                    'phone' => $normalizedPhone,
                    'sms_consent' => (bool) ($data['sms_consent'] ?? true),
                    'whatsapp_consent' => (bool) ($data['whatsapp_consent'] ?? true),
                    'consent_source' => $data['consent_source'] ?? 'staff',
                    'is_primary' => true,
                ], $actor);
            }

            return $patient;
        });

        $this->audit->record(
            'patients.create',
            $patient,
            ['patient_no' => $patient->patient_no, 'duplicate_of' => $duplicate?->id],
            actor: $actor,
        );

        return ['patient' => $patient, 'duplicate_of' => $duplicate];
    }

    public function update(Patient $patient, array $data, ?User $actor = null): Patient
    {
        $before = $patient->only(['first_name', 'last_name', 'birth_date', 'gender', 'email', 'notes']);

        $patient->forceFill([
            'first_name' => $data['first_name'] ?? $patient->first_name,
            'last_name' => $data['last_name'] ?? $patient->last_name,
            'birth_date' => array_key_exists('birth_date', $data) ? $data['birth_date'] : $patient->birth_date,
            'gender' => array_key_exists('gender', $data) ? $data['gender'] : $patient->gender,
            'email' => array_key_exists('email', $data) ? $data['email'] : $patient->email,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $patient->notes,
        ])->save();

        // Hasta adı değiştiyse "kendi" iletişim kayıtlarının adı da güncellenir.
        if (($data['first_name'] ?? null) || ($data['last_name'] ?? null)) {
            $patient->contacts()
                ->where('relation', 'self')
                ->update(['name' => $patient->full_name]);
        }

        $this->audit->record('patients.update', $patient, [
            'changed' => array_keys(array_diff_assoc($patient->only(array_keys($before)), $before)),
        ], before: $before, after: $patient->only(array_keys($before)), actor: $actor);

        return $patient;
    }

    public function archive(Patient $patient, ?User $actor = null): Patient
    {
        $patient->forceFill(['status' => Patient::STATUS_ARCHIVED])->save();

        $this->audit->record('patients.archive', $patient, ['patient_no' => $patient->patient_no], actor: $actor);

        return $patient;
    }

    /**
     * "İşlem yapılmayacak" işareti: hastayı silmeden kırmızı onay uyarısı
     * üretir; randevu oluşturmayı engellemez.
     */
    public function setRestriction(Patient $patient, bool $restricted, ?string $reason = null, ?User $actor = null): Patient
    {
        $reason = $reason !== null ? trim($reason) : null;
        $reason = $reason === '' ? null : $reason;
        $wasRestricted = (bool) $patient->is_restricted;

        $patient->forceFill([
            'is_restricted' => $restricted,
            'restriction_reason' => $restricted ? $reason : null,
            'restricted_at' => $restricted ? ($wasRestricted && $patient->restricted_at ? $patient->restricted_at : now()) : null,
            'restricted_by' => $restricted ? ($wasRestricted && $patient->restricted_by ? $patient->restricted_by : $actor?->id) : null,
        ])->save();

        $this->audit->record('patients.restriction.update', $patient, [
            'is_restricted' => $restricted,
            'reason' => $restricted ? $reason : null,
        ], actor: $actor);

        return $patient;
    }

    /**
     * Hastayı kalıcı olarak siler. Randevu, laboratuvar, fatura veya ödeme
     * kaydı bulunan hastalar silinemez (arşivleme/işaretleme önerilir).
     * Diğer alt kayıtlar (iletişim, not, belge, adres, izin) FK cascade ile
     * temizlenir; belge dosyaları özel depolamadan kaldırılır.
     */
    public function delete(Patient $patient, ?User $actor = null): void
    {
        $blockingRecords = [];

        if ($patient->appointments()->exists()) {
            $blockingRecords[] = 'randevu';
        }

        if (LabOrder::query()->where('patient_id', $patient->id)->exists()) {
            $blockingRecords[] = 'laboratuvar';
        }

        if (PatientInvoice::query()->where('patient_id', $patient->id)->exists()) {
            $blockingRecords[] = 'fatura';
        }

        if (PatientPayment::query()->where('patient_id', $patient->id)->exists()) {
            $blockingRecords[] = 'ödeme';
        }

        if ($blockingRecords !== []) {
            throw ValidationException::withMessages([
                'patient' => ['Bu hastaya ait '.implode(', ', $blockingRecords).' kaydı bulunduğu için kalıcı olarak silinemez. Hastayı arşivleyebilir veya “İşlem yapılmayacak” olarak işaretleyebilirsiniz.'],
            ]);
        }

        $metadata = [
            'patient_id' => $patient->id,
            'patient_no' => $patient->patient_no,
            'full_name' => $patient->full_name,
        ];

        $documents = $patient->documents()->get(['disk', 'path']);

        DB::transaction(function () use ($patient): void {
            $patient->delete();
        });

        foreach ($documents as $document) {
            Storage::disk($document->disk)->delete($document->path);
        }

        $this->audit->record('patients.delete', $patient, $metadata, actor: $actor);
    }

    /**
     * Aynı normalize telefona sahip aktif hasta araması (birincil numara veya
     * herhangi bir iletişim kaydı üzerinden).
     */
    public function findActiveByPhone(string $normalizedPhone, ?int $excludeId = null): ?Patient
    {
        return Patient::query()
            ->where('status', Patient::STATUS_ACTIVE)
            ->when($excludeId !== null, fn ($q) => $q->where('id', '!=', $excludeId))
            ->where(function ($q) use ($normalizedPhone) {
                $q->where('phone_primary', $normalizedPhone)
                    ->orWhereHas('contacts', fn ($c) => $c->where('phone', $normalizedPhone));
            })
            ->first();
    }
}
