<?php

namespace App\Modules\Laboratory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpecimenStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'specimen_status_history';

    protected $fillable = [
        'specimen_id',
        'from_status',
        'to_status',
        'changed_by',
        'reason',
    ];

    public function specimen(): BelongsTo
    {
        return $this->belongsTo(LabSpecimen::class, 'specimen_id');
    }
}
