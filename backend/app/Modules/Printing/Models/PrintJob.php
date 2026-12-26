<?php

namespace App\Modules\Printing\Models;

use App\Modules\Laboratory\Models\LabSpecimen;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrintJob extends Model
{
    use HasFactory;

    public const TYPE_SPECIMEN_LABEL = 'specimen_label';

    public const TYPE_TEST = 'test';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_CLAIMED = 'claimed';

    public const STATUS_PRINTED = 'printed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'printer_device_id',
        'specimen_id',
        'print_type',
        'status',
        'payload',
        'barcode_value',
        'attempts_count',
        'last_error',
        'claimed_at',
        'printed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'printed_at' => 'datetime',
            'attempts_count' => 'integer',
        ];
    }

    public function printerDevice(): BelongsTo
    {
        return $this->belongsTo(PrinterDevice::class);
    }

    public function specimen(): BelongsTo
    {
        return $this->belongsTo(LabSpecimen::class, 'specimen_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PrintJobAttempt::class)->orderBy('id');
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [self::STATUS_PRINTED, self::STATUS_FAILED, self::STATUS_CANCELLED], true);
    }
}
