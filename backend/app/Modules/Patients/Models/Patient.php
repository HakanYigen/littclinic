<?php

namespace App\Modules\Patients\Models;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public const GENDERS = ['male', 'female', 'other', 'unspecified'];

    protected $fillable = [
        'patient_no',
        'first_name',
        'last_name',
        'birth_date',
        'gender',
        'phone_primary',
        'email',
        'notes',
        'status',
        'is_restricted',
        'restriction_reason',
        'restricted_at',
        'restricted_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_restricted' => 'boolean',
            'restricted_at' => 'datetime',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PatientContact::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(PatientAddress::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(PatientConsent::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(PatientNote::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PatientTag::class, 'patient_tag_relations');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restrictedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restricted_by');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }
}
