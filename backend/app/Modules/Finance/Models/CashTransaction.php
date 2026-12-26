<?php

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\CashTransactionType;
use App\Modules\Users\Models\Company;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CashTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'cash_register_id',
        'transaction_type',
        'direction',
        'amount',
        'payment_method_id',
        'affects_physical_cash',
        'reference_type',
        'reference_id',
        'related_company_id',
        'description',
        'actor_id',
        'actor_display_name',
        'actor_display_color',
        'occurred_at',
        'reversal_of_id',
        'transfer_group',
        'cash_closing_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => CashTransactionType::class,
            'amount' => 'decimal:2',
            'affects_physical_cash' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'related_company_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
