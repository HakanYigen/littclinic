<?php

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Patients\Models\Patient;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PatientInvoice extends Model
{
    protected $fillable = [
        'invoice_no',
        'patient_id',
        'total_amount',
        'paid_amount',
        'status',
        'notes',
        'created_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PatientInvoiceItem::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function companyInvoiceRecords(): MorphMany
    {
        return $this->morphMany(CompanyInvoiceRecord::class, 'invoiceable');
    }

    public function remainingAmount(): string
    {
        return number_format(max(0, (float) $this->total_amount - (float) $this->paid_amount), 2, '.', '');
    }
}
