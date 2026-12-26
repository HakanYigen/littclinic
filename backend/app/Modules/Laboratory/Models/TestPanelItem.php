<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestPanelItem extends Model
{
    protected $fillable = [
        'test_panel_id',
        'laboratory_test_id',
    ];

    public function panel(): BelongsTo
    {
        return $this->belongsTo(TestPanel::class);
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(LaboratoryTest::class);
    }
}
