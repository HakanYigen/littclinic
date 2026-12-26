@php
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
    // Randevu CTA'sı WhatsApp'a gider; numara ülke kodlu biçime çevrilir.
    $appointmentUrl = \App\Shared\Support\WhatsApp::appointmentUrl(
        (string) ($settings['site.whatsapp'] ?? $settings['site.phone'] ?? ''),
    );
    if ($appointmentUrl === '') {
        $appointmentUrl = $settings['site.appointment_url'] ?? '';
    }
    if ($appointmentUrl === '') {
        $phone = $settings['site.phone'] ?? '';
        $appointmentUrl = $phone !== '' ? 'tel:'.preg_replace('/[^0-9+]/', '', $phone) : $siteBase.'/iletisim';
    }
    $ctaLabel = (string) ($content['cta_label'] ?? 'Randevunuzu oluşturun');
    $isAppointmentCta = \Illuminate\Support\Str::contains(mb_strtolower($ctaLabel), 'randevu');
    $ctaUrl = $isAppointmentCta ? $appointmentUrl : ($content['cta_url'] ?? $appointmentUrl);
    $ctaExternal = str_starts_with((string) $ctaUrl, 'http');
@endphp

<section class="cta-section" data-tone="ivory">
    <div class="container">
        <div class="cta-panel" data-reveal="fade">
            @if (! empty($content['eyebrow']))
                <p class="eyebrow eyebrow--light">{{ $content['eyebrow'] }}</p>
            @endif
            <h2 class="display-lg">{{ $content['heading'] ?? 'Sağlığınız için ilk adımı atın.' }}</h2>
            @if (! empty($content['subheading']))
                <p>{{ $content['subheading'] }}</p>
            @endif
            <div class="cta-actions">
                <a class="btn btn--light" href="{{ $ctaUrl }}" @if ($ctaExternal) target="_blank" rel="noopener" @endif>
                    {{ $ctaLabel }}
                    <span class="arrow" aria-hidden="true">↗</span>
                </a>
                <a class="btn btn--ghost-light" href="{{ $content['secondary_url'] ?? $siteBase.'/iletisim' }}">
                    {{ $content['secondary_label'] ?? 'Bize ulaşın' }}
                </a>
            </div>
        </div>
    </div>
</section>
