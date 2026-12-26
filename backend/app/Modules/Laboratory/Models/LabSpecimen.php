<?php

namespace App\Modules\Laboratory\Models;

use App\Modules\Laboratory\Enums\SpecimenStatus;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LabSpecimen extends Model
{
    use HasFactory;

    protected $fillable = [
        'lab_order_id',
        'specimen_type_id',
        'specimen_no',
        'status',
        'collected_at',
        'collected_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SpecimenStatus::class,
            'collected_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function specimenType(): BelongsTo
    {
        return $this->belongsTo(SpecimenType::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function specimenTests(): HasMany
    {
        return $this->hasMany(SpecimenTest::class, 'specimen_id');
    }

    public function barcode(): HasOne
    {
        return $this->hasOne(SpecimenBarcode::class, 'specimen_id')->where('is_active', true);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(SpecimenBarcode::class, 'specimen_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(SpecimenStatusHistory::class, 'specimen_id')->orderBy('created_at');
    }

    public function collectionEvents(): HasMany
    {
        return $this->hasMany(SpecimenCollectionEvent::class, 'specimen_id')->orderBy('created_at');
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class, 'specimen_id');
    }

    public function latestPrintJob(): ?PrintJob
    {
        return $this->printJobs()->orderByDesc('id')->first();
    }
}
