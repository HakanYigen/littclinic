<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecimenBarcode extends Model
{
    protected $fillable = [
        'specimen_id',
        'barcode_value',
        'symbology',
        'issued_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function specimen(): BelongsTo
    {
        return $this->belongsTo(LabSpecimen::class, 'specimen_id');
    }
}
