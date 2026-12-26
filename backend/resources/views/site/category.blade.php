@extends('site.layout')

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
        $appointmentExternal = str_starts_with($appointmentUrl, 'http');
    @endphp

    <section class="page-hero">
        <div class="container">
            <nav class="breadcrumbs" aria-label="Sayfa yolu">
                <a href="{{ $siteBase }}">Ana Sayfa</a>
                <span aria-hidden="true">/</span>
                <a href="{{ $siteBase }}/hizmetler">Hizmetler</a>
                <span aria-hidden="true">/</span>
                <span>{{ $category->name }}</span>
            </nav>
            <p class="eyebrow">Hizmet kategorisi</p>
            <h1 class="display-lg">{{ $category->name }}</h1>
            @if ($category->description)
                <p class="lede">{{ $category->description }}</p>
            @endif
            <div class="page-hero-meta">
                <span>{{ $category->services->count() }} hizmet</span>
            </div>
        </div>
    </section>

    <section class="section">
        <div class="container">
            @if ($category->image)
                <figure class="category-cover">
                    <img src="{{ $category->image }}" alt="{{ $category->name }}" loading="lazy" decoding="async">
                </figure>
            @endif

            <div class="category-list">
                @foreach ($category->services as $service)
                    <a class="category-row" href="{{ $siteBase }}/hizmet/{{ $service->slug }}">
                        <span class="category-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="category-name">{{ $service->name }}</span>
                        <p class="category-desc">{{ \Illuminate\Support\Str::limit($service->short_description ?: $service->description, 150) }}</p>
                        <span class="category-arrow" aria-hidden="true">↗</span>
                    </a>
                @endforeach
            </div>

            @if ($category->services->isEmpty())
                <p class="empty-note">Bu kategoride henüz yayınlanmış hizmet yok.</p>
            @endif
        </div>
    </section>

    @include('site.sections.cta', ['content' => [
        'eyebrow' => $category->name,
        'heading' => 'Sağlığınız için ilk adımı atın.',
        'subheading' => 'Hizmetler hakkında bilgi almak ve planlama yapmak için bize ulaşın.',
        'cta_label' => 'Randevunuzu oluşturun',
        'cta_url' => $appointmentUrl,
    ]])
@endsection
