<?php

namespace App\Modules\Finance\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashClosing extends Model
{
    public const STATUS_CLOSED = 'closed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'cash_register_id',
        'closing_date',
        'expected_cash',
        'counted_cash',
        'cash_difference',
        'pos_total',
        'transfer_total',
        'other_total',
        'notes',
        'status',
        'closed_by',
        'closed_at',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'closing_date' => 'date',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'cash_difference' => 'decimal:2',
            'pos_total' => 'decimal:2',
            'transfer_total' => 'decimal:2',
            'other_total' => 'decimal:2',
            'closed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(CashClosingDetail::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(CashClosingApproval::class);
    }

    public function isLocked(): bool
    {
        return in_array($this->status, [self::STATUS_CLOSED, self::STATUS_APPROVED], true);
    }
}
