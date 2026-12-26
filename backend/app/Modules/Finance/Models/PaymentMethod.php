<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    public const CASH = 'cash';

    public const POS = 'pos';

    public const TRANSFER = 'transfer';

    public const OTHER = 'other';

    protected $fillable = [
        'code',
        'name',
        'affects_physical_cash',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'affects_physical_cash' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
