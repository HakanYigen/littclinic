@php
    $asideLabel = $content['aside_label'] ?? 'Yaklaşımımız';
    $asideValue = $content['aside_value'] ?? '';
    $text = $content['heading'] ?? '';
    $accent = $content['accent'] ?? '';
    $footerText = $content['footer_text'] ?? '';
@endphp

<section class="statement" id="marka" data-tone="forest">
    <div class="container">
        <div class="statement-grid">
            <div class="statement-aside" data-reveal="fade">
                {{ $asideLabel }}
                @if ($asideValue)
                    <strong>{{ $asideValue }}</strong>
                @endif
            </div>

            <div>
                <p class="statement-text" data-line>
                    <span class="line-mask"><span>{{ $text }}</span></span>
                    @if ($accent)
                        <span class="line-mask"><span><em>{{ $accent }}</em></span></span>
                    @endif
                </p>

                <div class="statement-footer" data-reveal>
                    <span>{{ $footerText }}</span>
                    @if (! empty($content['footer_link_label']))
                        <a class="link-arrow" href="{{ $content['footer_link_url'] ?? '#' }}">
                            {{ $content['footer_link_label'] }}
                            <span aria-hidden="true">↗</span>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
