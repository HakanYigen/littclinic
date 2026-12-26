<?php

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    public const STATUS_NOT_CONFIGURED = 'not_configured';

    protected $fillable = [
        'notification_job_id',
        'channel',
        'provider',
        'provider_message_id',
        'status',
        'error_code',
        'error_message',
        'request_payload',
        'response_payload',
        'sent_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(NotificationJob::class, 'notification_job_id');
    }
}
