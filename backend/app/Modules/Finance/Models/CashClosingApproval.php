<?php

namespace App\Modules\Finance\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashClosingApproval extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'cash_closing_id',
        'approved_by',
        'decision',
        'notes',
    ];

    public function closing(): BelongsTo
    {
        return $this->belongsTo(CashClosing::class, 'cash_closing_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
