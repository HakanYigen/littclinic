<?php

namespace App\Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_READ = 'read';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'message',
        'status',
        'ip_address',
        'user_agent',
        'is_spam',
    ];

    protected function casts(): array
    {
        return ['is_spam' => 'boolean'];
    }
}
