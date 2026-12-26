<?php

namespace App\Modules\Cms\Models;

use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MediaAsset extends Model
{
    protected $table = 'media_library';

    protected $fillable = [
        'name',
        'disk',
        'path',
        'mime',
        'size',
        'alt_text',
        'uploaded_by',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return (string) SiteSetting::localizeMediaUrl(
            Storage::disk($this->disk)->url($this->path),
        );
    }
}
