<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    protected $fillable = ['patient_id', 'channel', 'opt_in', 'source'];

    protected function casts(): array
    {
        return ['opt_in' => 'boolean'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
