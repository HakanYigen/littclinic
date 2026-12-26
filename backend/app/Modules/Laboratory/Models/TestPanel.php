<?php

namespace App\Modules\Laboratory\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TestPanel extends Model
{
    protected $fillable = [
        'name',
        'code',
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function tests(): BelongsToMany
    {
        return $this->belongsToMany(LaboratoryTest::class, 'test_panel_items');
    }
}
