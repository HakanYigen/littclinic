<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Appointments\Models\AppointmentReminder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationJob extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'channel',
        'template_id',
        'appointment_reminder_id',
        'recipient_phone',
        'recipient_name',
        'dedup_key',
        'payload',
        'rendered_body',
        'status',
        'attempts',
        'scheduled_at',
        'provider_message_id',
        'error_code',
        'error_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class);
    }

    public function reminder(): BelongsTo
    {
        return $this->belongsTo(AppointmentReminder::class, 'appointment_reminder_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }
}
