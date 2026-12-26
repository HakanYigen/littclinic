@php
    $sanitizer = app(\App\Modules\Cms\Services\HtmlSanitizer::class);
    $align = ($content['align'] ?? 'left') === 'center' ? 'section-head section-head--center' : 'section-head';
@endphp

<section class="section {{ ($content['tone'] ?? '') === 'sage' ? 'section--sage' : (($content['tone'] ?? '') === 'cream' ? 'section--cream' : '') }}" id="{{ $content['anchor'] ?? 'icerik' }}" data-tone="{{ $content['tone'] ?? 'ivory' }}">
    <div class="container">
        @if (! empty($content['heading']) || ! empty($content['subheading']))
            <div class="{{ $align }}">
                <div>
                    @if (! empty($content['eyebrow']))
                        <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                    @endif
                    @if (! empty($content['heading']))
                        <h2 class="display-md" data-line>
                            <span class="line-mask"><span>{{ $content['heading'] }}</span></span>
                        </h2>
                    @endif
                    @if (! empty($content['subheading']))
                        <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="{{ ! empty($content['heading']) ? 'prose' : 'prose' }}" data-reveal style="{{ ! empty($content['heading']) ? '' : 'padding-top: 8px' }}">
            {!! $sanitizer->clean($content['body_html'] ?? '') !!}
        </div>

        @if (! empty($content['image']))
            <figure style="margin: 40px 0 0" data-reveal data-clip>
                <img src="{{ $content['image'] }}" alt="{{ $content['image_alt'] ?? '' }}" loading="lazy" decoding="async" style="border-radius: var(--radius-lg); width: 100%;">
                @if (! empty($content['image_caption']))
                    <figcaption class="text-muted" style="margin-top: 10px; font-size: 12px">{{ $content['image_caption'] }}</figcaption>
                @endif
            </figure>
        @endif
    </div>
</section>
