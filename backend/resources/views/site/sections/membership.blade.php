@php
    $plans = $content['plans'] ?? [];
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
    $fallbackUrl = $settings['site.appointment_url'] ?? $siteBase.'/iletisim';
@endphp

@if (! empty($plans))
    <section class="section" id="uyelik" data-tone="ivory">
        <div class="container">
            <div class="section-head">
                <div>
                    @if (! empty($content['eyebrow']))
                        <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                    @endif
                    <h2 class="display-md" data-line>
                        <span class="line-mask"><span>{{ $content['heading'] ?? 'Üyelik programları' }}</span></span>
                    </h2>
                    @if (! empty($content['subheading']))
                        <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                    @endif
                </div>
                <a class="link-arrow" href="{{ $siteBase }}/plus-abonelik" data-reveal>Üyelikleri karşılaştır <span aria-hidden="true">↗</span></a>
            </div>

            <div class="membership-grid" data-stagger>
                @foreach ($plans as $plan)
                    <article class="plan {{ ($plan['theme'] ?? '') === 'dark' ? 'plan--dark' : '' }}" data-reveal>
                        @if (! empty($plan['badge']))
                            <span class="plan-badge">{{ $plan['badge'] }}</span>
                        @endif
                        <h3>{{ $plan['name'] ?? '' }}</h3>
                        @if (! empty($plan['subtitle']))
                            <p class="plan-sub">{{ $plan['subtitle'] }}</p>
                        @endif

                        <p class="plan-price">
                            {{ $plan['price'] ?? 'Bilgi alın' }}
                            <small>{{ $plan['note'] ?? 'Güncel koşullar için bize ulaşın' }}</small>
                        </p>

                        @if (! empty($plan['features']))
                            <ul>
                                @foreach ($plan['features'] as $feature)
                                    <li>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif

                        <a class="btn {{ ($plan['theme'] ?? '') === 'dark' ? 'btn--light' : 'btn--primary' }}" href="{{ $plan['cta_url'] ?? $fallbackUrl }}">
                            {{ $plan['cta_label'] ?? 'Bilgi alın' }}
                            <span class="arrow" aria-hidden="true">↗</span>
                        </a>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
