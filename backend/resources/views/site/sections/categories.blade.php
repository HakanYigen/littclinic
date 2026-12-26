@php
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
    $items = $categories->map(fn ($category) => [
        'name' => $category->name,
        'description' => $category->description ?: $category->services->take(3)->pluck('name')->join(', '),
        'image' => $category->image,
        'url' => $siteBase.'/kategori/'.$category->slug,
        'count' => $category->services->count(),
    ]);

    if ($items->isEmpty() && ! empty($content['items'])) {
        $items = collect($content['items'])->map(fn ($item) => [
            'name' => $item['name'] ?? '',
            'description' => $item['description'] ?? '',
            'url' => $item['url'] ?? '#',
            'count' => null,
        ]);
    }
@endphp

<section class="section section--cream" id="hizmetler" data-tone="cream">
    <div class="container">
        <div class="section-head">
            <div>
                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif
                <h2 class="display-md" data-line>
                    <span class="line-mask"><span>{{ $content['heading'] ?? 'Hizmet alanlarımız' }}</span></span>
                </h2>
                @if (! empty($content['subheading']))
                    <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                @endif
            </div>
            @if (! empty($content['link_label']))
                <a class="link-arrow" href="{{ $content['link_url'] ?? $siteBase.'/hizmetler' }}" data-reveal>
                    {{ $content['link_label'] }} <span aria-hidden="true">↗</span>
                </a>
            @endif
        </div>

        <div class="category-list" data-stagger>
            @foreach ($items as $item)
                <a class="category-row {{ ! empty($item['image']) ? 'category-row--has-image' : '' }}" href="{{ $item['url'] }}" data-reveal>
                    @if (! empty($item['image']))
                        <span class="category-index">
                            <img class="category-thumb" src="{{ $item['image'] }}" alt="" loading="lazy" decoding="async">
                            <span class="category-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        </span>
                    @else
                        <span class="category-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    @endif
                    <span class="category-name">{{ $item['name'] }}</span>
                    <p class="category-desc">{{ \Illuminate\Support\Str::limit($item['description'], 150) }}</p>
                    <span class="category-arrow" aria-hidden="true">↗</span>
                </a>
            @endforeach
        </div>
    </div>
</section>
