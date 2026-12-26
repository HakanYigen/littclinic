<?php

namespace App\Modules\Appointments\Models;

use Illuminate\Database\Eloquent\Model;

class ResourceLock extends Model
{
    protected $fillable = [
        'resource_type',
        'resource_id',
        'lock_date',
    ];

    protected function casts(): array
    {
        return [
            'lock_date' => 'date',
        ];
    }
}
