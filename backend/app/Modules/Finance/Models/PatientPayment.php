<?php

namespace App\Modules\Finance\Models;

use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\Company;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PatientPayment extends Model
{
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'payment_no',
        'patient_id',
        'amount',
        'payment_method_id',
        'paying_company_id',
        'cash_register_id',
        'paid_at',
        'status',
        'notes',
        'created_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function payingCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'paying_company_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function cashTransactions(): MorphMany
    {
        return $this->morphMany(CashTransaction::class, 'reference');
    }

    /**
     * Faturalara dağıtılmamış tahsilat tutarı (hasta avansı / alacağı).
     */
    public function advanceAmount(): float
    {
        $allocated = $this->relationLoaded('allocations')
            ? (float) $this->allocations->sum('amount')
            : (float) $this->allocations()->sum('amount');

        return round(max(0, (float) $this->amount - $allocated), 2);
    }
}
