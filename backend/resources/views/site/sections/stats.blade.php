@php
    $items = $content['items'] ?? [];
@endphp

<section class="section section--sage" data-tone="sage">
    <div class="container">
        @if (! empty($content['heading']))
            <div class="section-head section-head--center">
                <div>
                    <h2 class="display-md" data-line>
                        <span class="line-mask"><span>{{ $content['heading'] }}</span></span>
                    </h2>
                    @if (! empty($content['subheading']))
                        <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="stats-grid" data-stagger>
            @foreach ($items as $item)
                <div class="stat-cell" data-reveal>
                    <strong @if (is_numeric($item['value'] ?? null)) data-count="{{ $item['value'] }}" @endif>{{ $item['value'] ?? '' }}</strong>
                    <span>{{ $item['label'] ?? '' }}</span>
                </div>
            @endforeach
        </div>
    </div>
</section>
