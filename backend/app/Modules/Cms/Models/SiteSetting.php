<?php

namespace App\Modules\Cms\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->first()?->value ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Yerel ortamda (localhost / 127.0.0.1) farklı bir porttan sunulurken
     * mutlak medya adresleri kırılmasın diye yol-göreli hale getirir.
     * Canlı alan adı (https://ornek.com/...) adreslerine dokunmaz.
     */
    public static function localizeMediaUrl(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $parts = parse_url($value);

        if ($parts === false || empty($parts['host'])) {
            return $value;
        }

        $host = strtolower($parts['host']);

        if (! in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            return $value;
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return $path.$query;
    }
}
