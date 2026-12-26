@php
    $items = $content['items'] ?? [];
@endphp

<section class="section section--cream" data-tone="cream">
    <div class="container">
        <div class="section-head">
            <div>
                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif
                <h2 class="display-md" data-line>
                    <span class="line-mask"><span>{{ $content['heading'] ?? 'Neden LittClinic?' }}</span></span>
                </h2>
                @if (! empty($content['subheading']))
                    <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                @endif
            </div>
        </div>

        <div class="trust-grid" data-stagger>
            @foreach ($items as $item)
                <div class="trust-item" data-reveal>
                    <strong>{{ $item['value'] ?? '' }}</strong>
                    <span>{{ $item['label'] ?? '' }}</span>
                </div>
            @endforeach
        </div>
    </div>
</section>
