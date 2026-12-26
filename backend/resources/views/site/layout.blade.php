<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @php
        $page = $page ?? null;
        $service = $service ?? null;
        $category = $category ?? null;
        $clinicName = $settings['site.clinic_name'] ?? 'LittClinic';
        $sitePrefix = trim((string) config('cms.public_prefix'), '/');
        $siteHome = url($sitePrefix !== '' ? '/'.$sitePrefix : '/');
        $pageTitle = $page?->seo?->title ?? ($page?->title ?? ($service->name ?? ($category->name ?? $clinicName)));
        $seoTitle = $pageTitle === $clinicName || str_contains($pageTitle, $clinicName)
            ? $pageTitle
            : $pageTitle.' · '.$clinicName;
        $seoDescription = $page?->seo?->description
            ?? ($service?->seo_description ?? $service?->short_description)
            ?? ($category?->description)
            ?? ($settings['site.tagline'] ?? '');
        $canonical = $page?->seo?->canonical ?? url()->current();
        $ogImage = $service?->featured_image
            ?: ($page?->seo?->ogImage?->url())
            ?: ($settings['site.og_image'] ?? '');
        // OG etiketi mutlak URL bekler; yerel ortamda (localhost/127.0.0.1)
        // medya adresleri test/geliştirme kolaylığı için yol-göreli kalır.
        if (is_string($ogImage) && str_starts_with($ogImage, '/') && ! in_array(strtolower(request()->getHost()), ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            $ogImage = url($ogImage);
        }
        $phone = $settings['site.phone'] ?? '';
        $phoneDigits = preg_replace('/[^0-9+]/', '', $phone);
        $whatsapp = $settings['site.whatsapp'] ?? $phoneDigits;
        $whatsappUrl = \App\Shared\Support\WhatsApp::appointmentUrl((string) $whatsapp);
        $appointmentUrl = $settings['site.appointment_url'] ?? '';
        if ($appointmentUrl === '') {
            $appointmentUrl = $phoneDigits !== '' ? 'tel:'.$phoneDigits : $siteHome.'/iletisim';
        }
        $appointmentLabel = $settings['site.appointment_label'] ?? 'Randevu Oluştur';
        $logoHeader = $settings['site.logo_header'] ?? '';
        $logoFooter = $settings['site.logo_footer'] ?? '';
        $favicon = $settings['site.favicon'] ?? '';
        $currentPath = '/'.ltrim(request()->path(), '/');
        $legalLinks = [
            ['label' => 'KVKK Aydınlatma Metni', 'url' => $siteHome.'/kvkk'],
            ['label' => 'Gizlilik Politikası', 'url' => $siteHome.'/gizlilik-politikasi'],
            ['label' => 'Kullanım Koşulları', 'url' => $siteHome.'/kullanim-kosullari'],
        ];
    @endphp

    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $seoDescription), 300) }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="robots" content="index,follow,max-image-preview:large">
    <meta name="theme-color" content="#f7f3ea">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $clinicName }}">
    <meta property="og:locale" content="tr_TR">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $seoDescription), 300) }}">
    <meta property="og:url" content="{{ $canonical }}">
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif

    <meta name="twitter:card" content="{{ $ogImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $seoDescription), 200) }}">

    <link rel="icon" href="{{ $favicon ?: asset('icon.svg') }}">
    <link rel="apple-touch-icon" href="{{ $favicon ?: asset('icon.svg') }}">

    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=fraunces:400,500,600,400i,500i|instrument-sans:400,500,600">

    @vite(['resources/css/site.css', 'resources/js/site/index.js'])

    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'MedicalBusiness',
            'name' => $clinicName,
            'url' => $siteHome,
            'telephone' => $phone ?: null,
            'email' => $settings['site.email'] ?? null,
            'address' => ($settings['site.address'] ?? null) ? [
                '@type' => 'PostalAddress',
                'streetAddress' => $settings['site.address'],
                'addressLocality' => 'Örnek İlçe',
                'addressRegion' => 'Örnek İl',
                'addressCountry' => 'TR',
            ] : null,
            'sameAs' => array_values(array_filter([
                $settings['site.social.instagram'] ?? null,
                $settings['site.social.facebook'] ?? null,
                $settings['site.social.linkedin'] ?? null,
            ])),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>

    @stack('head')
</head>
<body class="site-body {{ $page?->slug ?? ($service ? 'service-'.$service->slug : ($category ? 'category-'.$category->slug : '')) }}">
<a class="skip-link" href="#main">İçeriğe geç</a>

<div class="scroll-progress" data-progress aria-hidden="true"></div>

<header class="site-header" data-site-header>
    <div class="container header-inner">
        <a class="brand" href="{{ $siteHome }}">
            @if ($logoHeader)
                <img class="brand-image" src="{{ $logoHeader }}" alt="{{ $clinicName }}">
            @else
                <span class="brand-mark" aria-hidden="true">M</span>
                <span>
                    {{ $clinicName }}
                    <small>Sağlık &amp; Güzellik</small>
                </span>
            @endif
        </a>

        <nav class="main-nav" aria-label="Ana menü">
            @foreach ($menu as $item)
                @php
                    $itemPath = parse_url($item['url'], PHP_URL_PATH) ?? '';
                    $isCurrent = $itemPath !== '' && rtrim($itemPath, '/') === rtrim($currentPath, '/');
                    $hasCategories = str_contains(\Illuminate\Support\Str::lower($item['label']), 'hizmet') && $categories->isNotEmpty();
                @endphp

                @if (! empty($item['children']) || $hasCategories)
                    <div class="nav-drop">
                        <a href="{{ $item['url'] }}" @if ($isCurrent) aria-current="page" @endif>{{ $item['label'] }}</a>
                        <div class="nav-drop-panel">
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['url'] }}">{{ $child['label'] }}</a>
                            @endforeach
                            @if ($hasCategories)
                                @foreach ($categories as $categoryItem)
                                    <a href="{{ $siteHome }}/kategori/{{ $categoryItem->slug }}">{{ $categoryItem->name }}</a>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @else
                    <a href="{{ $item['url'] }}" @if ($isCurrent) aria-current="page" @endif>{{ $item['label'] }}</a>
                @endif
            @endforeach
        </nav>

        <div class="header-cta">
            <a class="header-panel" href="{{ url('/login') }}">Panele Giriş <span aria-hidden="true">↗</span></a>
            <a class="btn btn--primary" href="{{ $whatsappUrl ?: $appointmentUrl }}" @if ($whatsappUrl) target="_blank" rel="noopener" @endif>
                {{ $appointmentLabel }}
                <span class="arrow" aria-hidden="true">↗</span>
            </a>
            <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="mobile-menu" aria-label="Menüyü aç">
                <span></span>
                <span></span>
            </button>
        </div>
    </div>
</header>

<div class="mobile-menu" id="mobile-menu" data-mobile-menu aria-hidden="true">
    <nav aria-label="Mobil ana menü">
        @foreach ($menu as $item)
            <a href="{{ $item['url'] }}">
                {{ $item['label'] }}
                <span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
            </a>
        @endforeach
    </nav>

    <div class="mobile-menu-footer">
        <a class="btn btn--light" href="{{ $whatsappUrl ?: $appointmentUrl }}" @if ($whatsappUrl) target="_blank" rel="noopener" @endif>{{ $appointmentLabel }} <span class="arrow" aria-hidden="true">↗</span></a>
        <div class="mobile-menu-contact">
            @if ($phone)<a href="tel:{{ $phoneDigits }}">{{ $phone }}</a>@endif
            @if ($whatsappUrl)<a href="{{ $whatsappUrl }}" target="_blank" rel="noopener">WhatsApp</a>@endif
            @if (! empty($settings['site.email']))<a href="mailto:{{ $settings['site.email'] }}">{{ $settings['site.email'] }}</a>@endif
            @if (! empty($settings['site.address']))<span>{{ $settings['site.address'] }}</span>@endif
            <a href="{{ url('/login') }}">Panele Giriş</a>
        </div>
    </div>
</div>

<main id="main">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-top">
            <div class="footer-brand">
                <a class="brand" href="{{ $siteHome }}">
                    @if ($logoFooter)
                        <img class="brand-image" src="{{ $logoFooter }}" alt="{{ $clinicName }}">
                    @elseif ($logoHeader)
                        <img class="brand-image" src="{{ $logoHeader }}" alt="{{ $clinicName }}">
                    @else
                        <span class="brand-mark" aria-hidden="true">M</span>
                        <span>
                            {{ $clinicName }}
                            <small>Sağlık &amp; Güzellik</small>
                        </span>
                    @endif
                </a>
                <p>{{ $settings['site.tagline'] ?? '' }}</p>
            </div>

            <div class="footer-col">
                <h3>Keşfet</h3>
                <ul>
                    @foreach (array_slice($menu, 0, 6) as $item)
                        <li><a href="{{ $item['url'] }}">{{ $item['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>

            <div class="footer-col">
                <h3>Hizmetler</h3>
                <ul>
                    @foreach ($categories->take(4) as $categoryItem)
                        <li><a href="{{ $siteHome }}/kategori/{{ $categoryItem->slug }}">{{ $categoryItem->name }}</a></li>
                    @endforeach
                </ul>
            </div>

            <div class="footer-col">
                <h3>İletişim</h3>
                <ul>
                    @if (! empty($settings['site.address']))
                        <li><address>{{ $settings['site.address'] }}</address></li>
                    @endif
                    @if ($phone)
                        <li><a href="tel:{{ $phoneDigits }}">{{ $phone }}</a></li>
                    @endif
                    @if (! empty($settings['site.email']))
                        <li><a href="mailto:{{ $settings['site.email'] }}">{{ $settings['site.email'] }}</a></li>
                    @endif
                    @if (! empty($settings['site.social.instagram']))
                        <li><a href="{{ $settings['site.social.instagram'] }}" target="_blank" rel="noopener">Instagram</a></li>
                    @endif
                    @if (! empty($settings['site.social.facebook']))
                        <li><a href="{{ $settings['site.social.facebook'] }}" target="_blank" rel="noopener">Facebook</a></li>
                    @endif
                    @if (! empty($settings['site.social.linkedin']))
                        <li><a href="{{ $settings['site.social.linkedin'] }}" target="_blank" rel="noopener">LinkedIn</a></li>
                    @endif
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>© {{ now()->year }} {{ $clinicName }}. {{ $settings['site.footer_text'] ?? '' }}</p>
            <nav aria-label="Yasal bağlantılar">
                @foreach ($legalLinks as $link)
                    <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                @endforeach
                <a href="{{ url('/login') }}">Panele Giriş</a>
            </nav>
        </div>
    </div>
</footer>

@if ($whatsappUrl)
    <a class="whatsapp-float" href="{{ $whatsappUrl }}" target="_blank" rel="noopener" aria-label="WhatsApp'tan yazın">
        <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
            <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.25-1.38a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.91-4.45 9.91-9.91C21.96 6.45 17.5 2 12.04 2Zm0 18.15h-.01a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.11.82.83-3.04-.2-.31a8.2 8.2 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.24-8.24 2.2 0 4.27.86 5.82 2.42a8.18 8.18 0 0 1 2.41 5.83c0 4.54-3.7 8.23-8.24 8.23Zm4.52-6.16c-.25-.12-1.47-.72-1.7-.8-.23-.08-.4-.12-.57.12-.17.25-.65.8-.8.97-.15.17-.3.19-.55.06-.25-.12-1.06-.39-2.02-1.25-.75-.67-1.25-1.49-1.4-1.74-.15-.25-.02-.38.11-.5.11-.11.25-.3.37-.45.12-.15.17-.25.25-.42.08-.17.04-.31-.02-.44-.06-.12-.57-1.37-.78-1.88-.21-.5-.42-.43-.57-.44h-.48c-.17 0-.44.06-.67.31-.23.25-.88.86-.88 2.1 0 1.24.9 2.44 1.02 2.61.12.17 1.76 2.69 4.27 3.77.6.26 1.07.41 1.44.53.6.19 1.15.16 1.58.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.08.15-1.18-.06-.1-.23-.16-.48-.28Z"/>
        </svg>
        <span>WhatsApp</span>
    </a>
@endif

</body>
</html>
