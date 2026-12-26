<?php

namespace App\Shared\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'key',
        'endpoint',
        'response_code',
        'response_body',
    ];

    protected function casts(): array
    {
        return [
            'response_body' => 'array',
            'response_code' => 'integer',
        ];
    }
}
