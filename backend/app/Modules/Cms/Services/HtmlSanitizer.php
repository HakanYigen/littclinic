<?php

namespace App\Modules\Cms\Services;

/**
 * Kullanıcı tarafından girilen HTML'i güvenli hale getirir:
 * - script/style/iframe/object/embed tamamen kaldırılır (içerikleriyle)
 * - yalnızca allowlist etiketler kalır
 * - on* olay işleyicileri, javascript:/data:text/html URL'leri ve style temizlenir
 *
 * Not: DOM tabanlı bir sanitizer değildir; allowlist + regex savunmasıdır.
 * Serbest script asla çalıştırılmaz; şüpheli içerik testle doğrulanır.
 */
class HtmlSanitizer
{
    public function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Tehlikeli blokları içerikleriyle kaldır
        $html = preg_replace('/<(script|style|iframe|object|embed|form|input|textarea|select)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $html = preg_replace('/<(script|style|iframe|object|embed|form|input|textarea|select)\b[^>]*\/?>/i', '', $html) ?? $html;

        // Allowlist etiketler
        $allowed = config('cms.allowed_html_tags', []);
        $allowedString = implode('', array_map(fn (string $tag) => '<'.$tag.'>', $allowed));
        $html = strip_tags($html, $allowedString);

        // Olay işleyicileri (onclick, onerror, ...) ve style
        $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/\sstyle\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;

        // Tehlikeli URL şemaları
        $html = preg_replace('/\s(href|src)\s*=\s*("|\')?\s*(javascript|vbscript|data:text\/html)[^"\'>\s]*("|\')?/i', ' href="#"', $html) ?? $html;

        return trim($html);
    }

    /**
     * Düz metin alanları için kısa doğrulama (bölüm başlıkları vb.)
     */
    public function plain(?string $text, int $max = 500): string
    {
        return mb_substr(trim(strip_tags((string) $text)), 0, $max);
    }
}
