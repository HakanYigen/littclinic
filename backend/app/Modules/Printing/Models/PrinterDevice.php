<?php

namespace App\Modules\Printing\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrinterDevice extends Model
{
    use HasFactory;

    public const DRIVER_EPL2 = 'epl2';

    protected $fillable = [
        'name',
        'code',
        'driver',
        'queue_name',
        'agent_token_hash',
        'is_online',
        'last_seen_at',
        'is_active',
        'dpi',
        'label_width_mm',
        'label_length_mm',
        'created_by',
    ];

    protected $hidden = [
        'agent_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }
}
