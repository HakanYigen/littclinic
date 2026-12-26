@php
    $items = $content['items'] ?? [];
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
@endphp

<section class="section section--sage" id="nasil" data-tone="sage">
    <div class="container">
        <div class="steps-grid">
            <div class="steps-intro">
                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif
                <h2 class="display-md" data-line>
                    <span class="line-mask"><span>{{ $content['heading'] ?? 'Nasıl çalışır?' }}</span></span>
                </h2>
                @if (! empty($content['subheading']))
                    <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                @endif
                @if (! empty($content['link_label']))
                    <p style="margin-top: 26px" data-reveal>
                        <a class="link-arrow" href="{{ $content['link_url'] ?? $siteBase.'/iletisim' }}">{{ $content['link_label'] }} <span aria-hidden="true">↗</span></a>
                    </p>
                @endif
            </div>

            <div class="steps-list">
                @foreach ($items as $item)
                    <article class="step" data-reveal>
                        <span class="step-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <div>
                            <h3>{{ $item['title'] ?? '' }}</h3>
                            <p>{{ $item['text'] ?? '' }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </div>
</section>
