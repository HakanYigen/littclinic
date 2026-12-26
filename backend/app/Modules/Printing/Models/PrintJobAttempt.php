<?php

namespace App\Modules\Printing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJobAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'print_job_id',
        'printer_device_id',
        'status',
        'error',
        'agent_version',
    ];

    public function printJob(): BelongsTo
    {
        return $this->belongsTo(PrintJob::class);
    }
}
