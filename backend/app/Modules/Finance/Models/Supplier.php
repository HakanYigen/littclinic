<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = [
        'name',
        'contact_name',
        'phone',
        'email',
        'tax_office',
        'tax_number',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SupplierInvoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /**
     * Kalan borç: açık faturaların kalan toplamı.
     */
    public function remainingDebt(): string
    {
        $remaining = $this->invoices()
            ->where('status', '<>', 'cancelled')
            ->get()
            ->sum(fn (SupplierInvoice $invoice) => (float) $invoice->total_amount - (float) $invoice->paid_amount);

        return number_format(max(0, $remaining), 2, '.', '');
    }
}
