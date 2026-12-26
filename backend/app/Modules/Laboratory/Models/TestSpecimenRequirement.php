<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestSpecimenRequirement extends Model
{
    protected $fillable = [
        'laboratory_test_id',
        'specimen_type_id',
        'is_required',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
        ];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LaboratoryTest::class);
    }

    public function specimenType(): BelongsTo
    {
        return $this->belongsTo(SpecimenType::class);
    }
}
