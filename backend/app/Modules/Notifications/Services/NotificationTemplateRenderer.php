<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\NotificationTemplate;
use InvalidArgumentException;
use RuntimeException;

/**
 * Şablon doldurucu: yalnızca allowlist'teki değişkenler kullanılabilir.
 * Sağlık/tahlil bilgisi gibi hassas alanlar SMS/WhatsApp metnine konmaz.
 */
class NotificationTemplateRenderer
{
    /**
     * @param  array<string, string|int|float|null>  $variables
     */
    public function render(NotificationTemplate $template, array $variables): string
    {
        $allowed = config('notifications.allowed_variables', []);

        $unknownVariables = array_diff(array_keys($variables), $allowed);
        if ($unknownVariables !== []) {
            throw new InvalidArgumentException('İzin verilmeyen şablon değişkeni: '.implode(', ', $unknownVariables));
        }

        preg_match_all('/\{([a-z_]+)\}/', $template->body, $matches);
        $placeholders = array_values(array_unique($matches[1]));

        $unsupported = array_diff($placeholders, $allowed);
        if ($unsupported !== []) {
            throw new RuntimeException('Şablonda desteklenmeyen değişken: '.implode(', ', $unsupported));
        }

        $missing = array_diff($placeholders, array_keys($variables));
        if ($missing !== []) {
            throw new RuntimeException('Şablon için eksik değişken: '.implode(', ', $missing));
        }

        $replacements = [];
        foreach ($placeholders as $placeholder) {
            $replacements['{'.$placeholder.'}'] = (string) $variables[$placeholder];
        }

        return strtr($template->body, $replacements);
    }
}
