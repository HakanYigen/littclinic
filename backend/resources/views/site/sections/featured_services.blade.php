@php
    $ids = collect($content['service_ids'] ?? [])->filter()->map(fn ($id) => (int) $id);
    $items = $ids->isNotEmpty()
        ? $ids->map(fn ($id) => $services->firstWhere('id', $id))->filter()
        : $featuredServices->take(4);
    $items = $items->take(4)->values();
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
    $classes = ['featured-card--wide', 'featured-card--tall', 'featured-card--half', 'featured-card--half'];
@endphp

@if ($items->isNotEmpty())
    <section class="section" id="one-cikan" data-tone="ivory">
        <div class="container">
            <div class="section-head">
                <div>
                    @if (! empty($content['eyebrow']))
                        <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                    @endif
                    <h2 class="display-md" data-line>
                        <span class="line-mask"><span>{{ $content['heading'] ?? 'Öne çıkan hizmetler' }}</span></span>
                    </h2>
                    @if (! empty($content['subheading']))
                        <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                    @endif
                </div>
                <a class="link-arrow" href="{{ $siteBase }}/hizmetler" data-reveal>
                    Tüm hizmetler <span aria-hidden="true">↗</span>
                </a>
            </div>

            <div class="featured-grid" data-stagger>
                @foreach ($items as $service)
                    <a class="featured-card {{ $classes[$loop->index] ?? 'featured-card--half' }} {{ $service->featured_image ? 'has-photo' : '' }}" href="{{ $siteBase }}/hizmet/{{ $service->slug }}" data-reveal data-clip>
                        @if ($service->featured_image)
                            <img class="featured-card-photo" src="{{ $service->featured_image }}" alt="{{ $service->name }}" loading="lazy" decoding="async">
                        @endif
                        <span class="featured-card-visual" aria-hidden="true"></span>
                        <span class="featured-card-top">
                            <span class="tag">{{ $service->category?->name ?? 'LittClinic' }}</span>
                            <span class="card-index">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        </span>
                        <span class="featured-card-body">
                            <h3>{{ $service->name }}</h3>
                            <p>{{ $service->short_description ?: \Illuminate\Support\Str::limit($service->description, 130) }}</p>
                        </span>
                        <span class="featured-card-foot">
                            <span>{{ $service->duration_minutes }} dk</span>
                            <span>İncele <span aria-hidden="true">↗</span></span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
