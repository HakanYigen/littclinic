<?php

namespace App\Modules\Patients\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientContact;
use App\Modules\Users\Models\User;
use App\Shared\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Çoklu iletişim kişileri: hasta başına tek birincil kayıt (DB kısıtı +
 * transaction garantisi), telefon normalizasyonu, izin (consent) izleri.
 */
class PatientContactService
{
    public function __construct(private readonly AuditService $audit) {}

    public function add(Patient $patient, array $data, ?User $actor = null): PatientContact
    {
        $phone = PhoneNormalizer::normalize((string) $data['phone']);
        $isPrimary = (bool) ($data['is_primary'] ?? false);
        $hasConsent = (bool) ($data['sms_consent'] ?? true) || (bool) ($data['whatsapp_consent'] ?? true);

        $contact = DB::transaction(function () use ($patient, $data, $phone, $isPrimary, $hasConsent): PatientContact {
            if ($isPrimary) {
                $patient->contacts()->whereNotNull('is_primary')->update(['is_primary' => null]);
            }

            $contact = $patient->contacts()->create([
                'relation' => $data['relation'] ?? 'other',
                'name' => $data['name'],
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'sms_consent' => (bool) ($data['sms_consent'] ?? true),
                'whatsapp_consent' => (bool) ($data['whatsapp_consent'] ?? true),
                'consent_at' => $hasConsent ? now() : null,
                'consent_source' => $hasConsent ? ($data['consent_source'] ?? 'staff') : null,
                'is_active' => true,
                'is_primary' => $isPrimary,
            ]);

            if ($isPrimary) {
                $patient->forceFill(['phone_primary' => $phone])->save();
            }

            return $contact;
        });

        $this->audit->record('patients.contact.create', $patient, [
            'contact_id' => $contact->id,
            'relation' => $contact->relation,
            'phone' => $contact->phone,
            'is_primary' => $contact->is_primary,
        ], actor: $actor);

        return $contact;
    }

    public function update(PatientContact $contact, array $data, ?User $actor = null): PatientContact
    {
        $beforeConsents = [
            'sms_consent' => $contact->sms_consent,
            'whatsapp_consent' => $contact->whatsapp_consent,
        ];

        DB::transaction(function () use ($contact, $data, $beforeConsents): void {
            if (isset($data['phone'])) {
                $contact->phone = PhoneNormalizer::normalize((string) $data['phone']);
            }

            if (array_key_exists('sms_consent', $data)) {
                $contact->sms_consent = (bool) $data['sms_consent'];
            }

            if (array_key_exists('whatsapp_consent', $data)) {
                $contact->whatsapp_consent = (bool) $data['whatsapp_consent'];
            }

            foreach (['relation', 'name', 'email'] as $field) {
                if (array_key_exists($field, $data)) {
                    $contact->{$field} = $data[$field];
                }
            }

            // İzin değeri değiştiyse izin kaydı tazelenir (KVKK izi).
            if ($beforeConsents !== [
                'sms_consent' => $contact->sms_consent,
                'whatsapp_consent' => $contact->whatsapp_consent,
            ]) {
                $contact->consent_at = now();
                $contact->consent_source = $data['consent_source'] ?? 'staff';
            }

            $contact->save();

            if ($contact->is_primary) {
                $contact->patient->forceFill(['phone_primary' => $contact->phone])->save();
            }
        });

        $this->audit->record('patients.contact.update', $contact->patient, [
            'contact_id' => $contact->id,
            'consent_changed' => $beforeConsents !== [
                'sms_consent' => $contact->sms_consent,
                'whatsapp_consent' => $contact->whatsapp_consent,
            ],
        ], actor: $actor);

        return $contact->fresh();
    }

    public function makePrimary(Patient $patient, PatientContact $contact, ?User $actor = null): PatientContact
    {
        $contact = DB::transaction(function () use ($patient, $contact): PatientContact {
            $patient->contacts()->whereNotNull('is_primary')->update(['is_primary' => null]);

            $contact->forceFill(['is_primary' => 1, 'is_active' => true])->save();

            $patient->forceFill(['phone_primary' => $contact->phone])->save();

            return $contact;
        });

        $this->audit->record('patients.contact.make_primary', $patient, [
            'contact_id' => $contact->id,
            'phone' => $contact->phone,
        ], actor: $actor);

        return $contact;
    }

    public function deactivate(PatientContact $contact, ?User $actor = null): PatientContact
    {
        if ($contact->is_primary) {
            throw ValidationException::withMessages([
                'contact' => ['Birincil iletişim kaydı pasife alınamaz. Önce başka bir kaydı birincil yapın.'],
            ]);
        }

        $contact->forceFill(['is_active' => false])->save();

        $this->audit->record('patients.contact.deactivate', $contact->patient, [
            'contact_id' => $contact->id,
        ], actor: $actor);

        return $contact;
    }
}
