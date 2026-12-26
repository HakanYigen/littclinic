<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestPreparationInstruction extends Model
{
    protected $fillable = [
        'laboratory_test_id',
        'instruction',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LaboratoryTest::class);
    }
}
