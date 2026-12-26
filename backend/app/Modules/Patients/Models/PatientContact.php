<?php

namespace App\Modules\Patients\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientContact extends Model
{
    use HasFactory;

    public const RELATIONS = [
        'self',
        'spouse',
        'parent',
        'child',
        'sibling',
        'legal_representative',
        'caregiver',
        'other',
    ];

    protected $fillable = [
        'patient_id',
        'relation',
        'name',
        'phone',
        'email',
        'sms_consent',
        'whatsapp_consent',
        'consent_at',
        'consent_source',
        'is_active',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'sms_consent' => 'boolean',
            'whatsapp_consent' => 'boolean',
            'is_active' => 'boolean',
            'consent_at' => 'datetime',
        ];
    }

    /**
     * is_primary kolonu raw tutulur (1 veya NULL); bool cast yapılmaz çünkü
     * NULL'ı false'a çevirmek unique(patient_id, is_primary) kısıtını bozar.
     */
    public function getIsPrimaryAttribute(): bool
    {
        return (bool) ($this->attributes['is_primary'] ?? false);
    }

    public function setIsPrimaryAttribute(?bool $value): void
    {
        $this->attributes['is_primary'] = $value ? 1 : null;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
