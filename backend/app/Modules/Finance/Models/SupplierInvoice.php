<?php

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Users\Models\Company;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SupplierInvoice extends Model
{
    protected $fillable = [
        'supplier_id',
        'expense_category_id',
        'invoice_no',
        'invoice_date',
        'due_date',
        'total_amount',
        'paid_amount',
        'status',
        'description',
        'invoice_company_id',
        'file_path',
        'created_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'invoice_date' => 'date',
            'due_date' => 'date',
            'total_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function invoiceCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'invoice_company_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierInvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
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
