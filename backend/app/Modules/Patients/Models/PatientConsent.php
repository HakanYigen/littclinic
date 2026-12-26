<?php

namespace App\Modules\Patients\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientConsent extends Model
{
    protected $fillable = [
        'patient_id',
        'consent_type',
        'status',
        'captured_at',
        'source',
        'policy_version',
        'evidence',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'evidence' => 'array',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
