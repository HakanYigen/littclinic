<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashClosingDetail extends Model
{
    protected $fillable = [
        'cash_closing_id',
        'payment_method_id',
        'expected_amount',
        'counted_amount',
        'difference',
    ];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:2',
            'counted_amount' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public function closing(): BelongsTo
    {
        return $this->belongsTo(CashClosing::class, 'cash_closing_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
