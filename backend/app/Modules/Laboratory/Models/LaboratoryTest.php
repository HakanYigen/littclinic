<?php

namespace App\Modules\Laboratory\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaboratoryTest extends Model
{
    protected $fillable = [
        'category_id',
        'code',
        'name',
        'description',
        'is_active',
        'is_approved',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_approved' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TestCategory::class, 'category_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function specimenRequirements(): HasMany
    {
        return $this->hasMany(TestSpecimenRequirement::class);
    }

    public function preparationInstructions(): HasMany
    {
        return $this->hasMany(TestPreparationInstruction::class)->orderBy('sort_order');
    }

    public function panels(): BelongsToMany
    {
        return $this->belongsToMany(TestPanel::class, 'test_panel_items');
    }

    /**
     * Katalog güvenliği: yalnızca aktif ve onaylı tahliller kullanılabilir.
     */
    public function isUsable(): bool
    {
        return $this->is_active && $this->is_approved;
    }
}
