<?php

namespace App\Modules\Services\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    protected $fillable = [
        'category_id',
        'code',
        'slug',
        'name',
        'description',
        'short_description',
        'full_description',
        'featured_image',
        'gallery',
        'seo_title',
        'seo_description',
        'duration_minutes',
        'is_bookable',
        'is_lab_related',
        'is_active',
        'is_featured',
        'sort_order',
        'cta_label',
        'cta_url',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'is_bookable' => 'boolean',
            'is_lab_related' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
            'gallery' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }
}
