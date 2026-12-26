<?php

return [
    // Kurumsal sitenin yayın yolu. Üretimde siteyi köke almak için ''
    // yapılabilir (SPA o zaman /panel altına taşınır). Şimdilik /site.
    'public_prefix' => env('CMS_PUBLIC_PREFIX', 'site'),

    // Blok tipleri ve editörde desteklenen içerik alanları
    'section_types' => [
        'hero' => 'Hero',
        'statement' => 'Marka ifadesi',
        'categories' => 'Hizmet kategorileri',
        'featured_services' => 'Öne çıkan hizmetler',
        'steps' => 'Nasıl çalışır',
        'team' => 'Ekip',
        'membership' => 'Üyelik planları',
        'trust' => 'Güven / doğrulanmış bilgiler',
        'rich_text' => 'Zengin metin',
        'stats' => 'İstatistikler',
        'services' => 'Hizmet listesi',
        'faq' => 'S.S.S.',
        'testimonials' => 'Referanslar',
        'cta' => 'CTA banner',
        'contact' => 'İletişim formu',
    ],

    // İzin verilen HTML etiketleri (sanitizer allowlist)
    'allowed_html_tags' => [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li',
        'h2', 'h3', 'h4', 'blockquote', 'a',
    ],

    'default_settings' => [
        'site.clinic_name' => 'LittClinic',
        'site.tagline' => 'Küçük Klinik Yönetim Sistemi',
        'site.phone' => '',
        'site.email' => '',
        'site.address' => '',
        'site.footer_text' => '',
        'site.appointment_url' => '/site/iletisim',
        'site.appointment_label' => 'Randevu Oluştur',
        'site.whatsapp' => '',
        'site.map_url' => '',
        'site.logo_header' => '',
        'site.logo_footer' => '',
        'site.favicon' => '',
        'site.og_image' => '',
        'site.social.instagram' => '',
        'site.social.facebook' => '',
        'site.social.linkedin' => '',
    ],
];
