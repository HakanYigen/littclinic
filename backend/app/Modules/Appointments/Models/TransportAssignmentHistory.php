<?php

namespace App\Modules\Appointments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportAssignmentHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'transport_assignment_history';

    protected $fillable = [
        'transport_assignment_id',
        'event',
        'changed_by',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TransportAssignment::class, 'transport_assignment_id');
    }
}
