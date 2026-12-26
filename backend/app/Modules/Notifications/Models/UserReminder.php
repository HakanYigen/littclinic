<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kişiye özel panel içi hatırlatıcı: `remind_at` zamanı gelince hedef
 * kullanıcının ekranında bildirim (modal) olarak gösterilir.
 */
class UserReminder extends Model
{
    protected $table = 'user_reminders';

    protected $fillable = [
        'user_id',
        'created_by',
        'title',
        'remind_at',
        'dismissed_at',
    ];

    protected function casts(): array
    {
        return [
            'remind_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
