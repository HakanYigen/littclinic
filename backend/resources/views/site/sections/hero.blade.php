@php
    $isCinematic = ($content['variant'] ?? null) === 'cinematic'
        || (($content['variant'] ?? null) === null && ($page?->slug === 'home'));
    $heading = $content['heading'] ?? ($page->title ?? '');
    $accent = $content['accent'] ?? null;
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
    // Randevu CTA'ları WhatsApp'a gider; numara ülke kodlu biçime çevrilir.
    $appointmentUrl = \App\Shared\Support\WhatsApp::appointmentUrl(
        (string) ($settings['site.whatsapp'] ?? $settings['site.phone'] ?? ''),
    );
    if ($appointmentUrl === '') {
        $appointmentUrl = $settings['site.appointment_url'] ?? '';
    }
    if ($appointmentUrl === '') {
        $appointmentUrl = ($settings['site.phone'] ?? '') !== ''
            ? 'tel:'.preg_replace('/[^0-9+]/', '', $settings['site.phone'])
            : $siteBase.'/iletisim';
    }
    $appointmentExternal = str_starts_with($appointmentUrl, 'http');
@endphp

@if ($isCinematic)
    <section class="hero" data-hero data-tone="ivory">
        <div class="container hero-grid">
            <div class="hero-copy">
                @if (! empty($content['eyebrow']))
                    <p class="hero-kicker" data-hero-kicker><i aria-hidden="true"></i>{{ $content['eyebrow'] }}</p>
                @endif

                <h1 data-hero-title>
                    <span class="hero-line"><span data-hero-line>{{ $heading }}</span></span>
                    @if ($accent)
                        <span class="hero-line"><span data-hero-line><em>{{ $accent }}</em></span></span>
                    @endif
                </h1>

                @if (! empty($content['subheading']))
                    <p class="hero-sub" data-hero-sub>{{ $content['subheading'] }}</p>
                @endif

                <div class="hero-actions">
                    @if (! empty($content['cta_label']))
                        @php
                            $heroPrimaryLabel = (string) $content['cta_label'];
                            $heroPrimaryUrl = \Illuminate\Support\Str::contains(mb_strtolower($heroPrimaryLabel), 'randevu')
                                ? $appointmentUrl
                                : ($content['cta_url'] ?? '#hizmetler');
                        @endphp
                        <a class="btn btn--primary" href="{{ $heroPrimaryUrl }}" data-hero-action @if (str_starts_with($heroPrimaryUrl, 'http')) target="_blank" rel="noopener" @endif>
                            {{ $heroPrimaryLabel }}
                            <span class="arrow" aria-hidden="true">↗</span>
                        </a>
                    @endif
                    @php
                        $heroSecondaryLabel = (string) ($content['secondary_label'] ?? 'Randevu Oluştur');
                        $heroSecondaryUrl = \Illuminate\Support\Str::contains(mb_strtolower($heroSecondaryLabel), 'randevu')
                            ? $appointmentUrl
                            : ($content['secondary_url'] ?? $appointmentUrl);
                    @endphp
                    <a class="btn btn--outline" href="{{ $heroSecondaryUrl }}" data-hero-action @if (str_starts_with($heroSecondaryUrl, 'http')) target="_blank" rel="noopener" @endif>
                        {{ $heroSecondaryLabel }}
                    </a>
                </div>

                @if (! empty($content['meta']) && is_array($content['meta']))
                    <div class="hero-meta">
                        @foreach ($content['meta'] as $meta)
                            <div data-hero-meta>
                                <strong>{{ $meta['value'] ?? '' }}</strong>
                                <span>{{ $meta['label'] ?? '' }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="hero-visual {{ ! empty($content['image']) ? 'has-photo' : '' }}" data-hero-visual>
                <div class="hero-visual-frame" aria-hidden="true"></div>
                @if (! empty($content['image']))
                    <img class="hero-photo" src="{{ $content['image'] }}" alt="{{ $content['image_alt'] ?? '' }}" fetchpriority="high" decoding="async">
                @endif
                <div class="hero-fallback" aria-hidden="true"></div>
                <canvas class="hero-canvas" data-hero-canvas aria-hidden="true"></canvas>

                @if (! empty($content['badge_one']))
                    <div class="hero-badge hero-badge--one">
                        <i aria-hidden="true">✳</i>
                        <span>{{ $content['badge_one'] }}</span>
                    </div>
                @endif

                @if (! empty($content['badge_two']))
                    <div class="hero-badge hero-badge--two">
                        <i aria-hidden="true">↗</i>
                        <span>{{ $content['badge_two'] }}</span>
                    </div>
                @endif
            </div>
        </div>

        <a class="scroll-cue" href="#marka">
            Keşfet
            <span aria-hidden="true">↓</span>
        </a>
    </section>
@else
    <section class="page-hero {{ ($content['tone'] ?? '') === 'dark' ? 'page-hero--dark' : '' }} {{ ! empty($content['image']) ? 'has-photo' : '' }}">
        <div class="container">
            <div class="{{ ! empty($content['image']) ? 'page-hero-grid' : '' }}">
                <div class="page-hero-copy">
                <nav class="breadcrumbs" aria-label="Sayfa yolu">
                    <a href="{{ $siteBase }}">Ana Sayfa</a>
                    <span aria-hidden="true">/</span>
                    <span>{{ $heading }}</span>
                </nav>

                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif

                <h1 class="display-lg">{{ $heading }}@if ($accent) <em class="serif-italic">{{ $accent }}</em>@endif</h1>

                @if (! empty($content['subheading']))
                    <p class="lede">{{ $content['subheading'] }}</p>
                @endif

                @if (! empty($content['meta']) && is_array($content['meta']))
                    <div class="page-hero-meta">
                        @foreach ($content['meta'] as $meta)
                            <span>{{ $meta['value'] ?? '' }} {{ $meta['label'] ?? '' }}</span>
                        @endforeach
                    </div>
                @endif

                @if (! empty($content['cta_label']))
                    @php
                        $heroPrimaryLabel = (string) $content['cta_label'];
                        $heroPrimaryUrl = \Illuminate\Support\Str::contains(mb_strtolower($heroPrimaryLabel), 'randevu')
                            ? $appointmentUrl
                            : ($content['cta_url'] ?? $appointmentUrl);
                    @endphp
                    <div class="hero-actions">
                        <a class="btn btn--primary" href="{{ $heroPrimaryUrl }}" @if (str_starts_with($heroPrimaryUrl, 'http')) target="_blank" rel="noopener" @endif>{{ $heroPrimaryLabel }} <span class="arrow" aria-hidden="true">↗</span></a>
                        @if (! empty($content['secondary_label']))
                            @php
                                $heroSecondaryLabel = (string) $content['secondary_label'];
                                $heroSecondaryUrl = \Illuminate\Support\Str::contains(mb_strtolower($heroSecondaryLabel), 'randevu')
                                    ? $appointmentUrl
                                    : ($content['secondary_url'] ?? '#icerik');
                            @endphp
                            <a class="btn btn--outline" href="{{ $heroSecondaryUrl }}" @if (str_starts_with($heroSecondaryUrl, 'http')) target="_blank" rel="noopener" @endif>{{ $heroSecondaryLabel }}</a>
                        @endif
                    </div>
                @endif
                </div>

                @if (! empty($content['image']))
                    <figure class="page-hero-photo">
                        <img src="{{ $content['image'] }}" alt="{{ $content['image_alt'] ?? '' }}" loading="lazy" decoding="async">
                    </figure>
                @endif
            </div>
        </div>
    </section>
@endif
