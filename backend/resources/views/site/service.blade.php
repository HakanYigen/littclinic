@extends('site.layout')

@push('head')
    @if ($service->seo_title)
        <meta name="service-name" content="{{ $service->seo_title }}">
    @endif
@endpush

@section('content')
    @php
        $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
        $phone = $settings['site.phone'] ?? '';
        $phoneDigits = preg_replace('/[^0-9+]/', '', $phone);
        // Randevu CTA'sı WhatsApp'a gider; numara ülke kodlu biçime çevrilir.
        $appointmentUrl = \App\Shared\Support\WhatsApp::appointmentUrl(
            (string) ($settings['site.whatsapp'] ?? $phone),
        );
        if ($appointmentUrl === '') {
            $appointmentUrl = $settings['site.appointment_url'] ?? '';
        }
        if ($appointmentUrl === '') {
            $appointmentUrl = $phoneDigits !== '' ? 'tel:'.$phoneDigits : $siteBase.'/iletisim';
        }
        $serviceCtaLabel = $service->cta_label ?: 'Randevu / bilgi al';
        $serviceCtaUrl = \Illuminate\Support\Str::contains(mb_strtolower($serviceCtaLabel), 'randevu')
            ? $appointmentUrl
            : ($service->cta_url ?: $appointmentUrl);
        $serviceCtaExternal = str_starts_with((string) $serviceCtaUrl, 'http');
        $sanitizer = app(\App\Modules\Cms\Services\HtmlSanitizer::class);
        $body = $service->full_description ?: $service->description;
    @endphp

    <section class="page-hero">
        <div class="container">
            <nav class="breadcrumbs" aria-label="Sayfa yolu">
                <a href="{{ $siteBase }}">Ana Sayfa</a>
                <span aria-hidden="true">/</span>
                <a href="{{ $siteBase }}/hizmetler">Hizmetler</a>
                @if ($service->category)
                    <span aria-hidden="true">/</span>
                    <a href="{{ $siteBase }}/kategori/{{ $service->category->slug }}">{{ $service->category->name }}</a>
                @endif
                <span aria-hidden="true">/</span>
                <span>{{ $service->name }}</span>
            </nav>

            <p class="eyebrow">{{ $service->category?->name ?? 'LittClinic hizmetleri' }}</p>
            <h1 class="display-lg">{{ $service->name }}</h1>
            @if ($service->short_description || $service->description)
                <p class="lede">{{ $service->short_description ?: $service->description }}</p>
            @endif
            <div class="page-hero-meta">
                <span>{{ $service->duration_minutes }} dakika</span>
                @if ($service->category)<span>{{ $service->category->name }}</span>@endif
            </div>
        </div>
    </section>

    <section class="section">
        <div class="container">
            <div class="service-layout">
                <div class="service-body" data-reveal>
                    @if ($service->featured_image)
                        <figure class="service-featured">
                            <img src="{{ $service->featured_image }}" alt="{{ $service->name }}" loading="lazy" decoding="async">
                        </figure>
                    @endif

                    @if ($body)
                        <div class="prose">
                            {!! $sanitizer->clean($body) !!}
                        </div>
                    @else
                        <p class="empty-note">Bu hizmetin ayrıntılı açıklaması yönetim panelinden eklenecektir.</p>
                    @endif

                    @if (! empty($service->gallery) && is_array($service->gallery))
                        <div class="service-gallery">
                            @foreach ($service->gallery as $image)
                                <img src="{{ $image }}" alt="{{ $service->name }}" loading="lazy" decoding="async" width="640" height="480">
                            @endforeach
                        </div>
                    @endif
                </div>

                <aside class="service-aside">
                    <h3>Bu hizmet için</h3>
                    <p>Uygunluk, süre ve planlama için ekibimizle iletişime geçin.</p>
                    <dl>
                        @if ($service->category)
                            <div><dt>Kategori</dt><dd>{{ $service->category->name }}</dd></div>
                        @endif
                        <div><dt>Süre</dt><dd>{{ $service->duration_minutes }} dk</dd></div>
                        <div><dt>Hizmet kodu</dt><dd>{{ $service->code }}</dd></div>
                    </dl>
                    <a class="btn btn--primary" href="{{ $serviceCtaUrl }}" @if ($serviceCtaExternal) target="_blank" rel="noopener" @endif>
                        {{ $serviceCtaLabel }}
                        <span class="arrow" aria-hidden="true">↗</span>
                    </a>
                    @if (! empty($settings['site.whatsapp']))
                        <a class="btn btn--outline" href="{{ \App\Shared\Support\WhatsApp::url((string) $settings['site.whatsapp']) }}" target="_blank" rel="noopener">WhatsApp'tan yazın</a>
                    @endif
                </aside>
            </div>

            @if ($related->isNotEmpty())
                <div style="margin-top: var(--section-y)">
                    <div class="section-head">
                        <div>
                            <p class="eyebrow">İlgili hizmetler</p>
                            <h2 class="display-sm">Bunlar da ilginizi çekebilir</h2>
                        </div>
                    </div>
                    <div class="related-services">
                        @foreach ($related as $item)
                            <a class="related-card" href="{{ $siteBase }}/hizmet/{{ $item->slug }}">
                                <h4>{{ $item->name }}</h4>
                                <span>{{ $item->duration_minutes }} dk · İncele ↗</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>

    @include('site.sections.cta', ['content' => [
        'eyebrow' => 'LittClinic',
        'heading' => 'Sağlığınız için ilk adımı atın.',
        'subheading' => 'Size uygun hizmet ve planlama için ekibimizle iletişime geçin.',
        'cta_label' => 'Randevunuzu oluşturun',
        'cta_url' => $appointmentUrl,
    ]])
@endsection
