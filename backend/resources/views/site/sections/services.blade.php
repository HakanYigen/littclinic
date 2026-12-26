@php
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
    $groups = $categories->filter(fn ($category) => $category->services->isNotEmpty());
    $totalServices = $services->count();
    $showChart = (bool) ($content['show_chart'] ?? false);
@endphp

<section class="section {{ ($content['tone'] ?? '') === 'sage' ? 'section--sage' : (($content['tone'] ?? '') === 'cream' ? 'section--cream' : '') }}" id="{{ $content['anchor'] ?? 'hizmet-listesi' }}" data-tone="{{ $content['tone'] ?? 'ivory' }}">
    <div class="container">
        <div class="section-head">
            <div>
                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif
                <h2 class="display-md" data-line>
                    <span class="line-mask"><span>{{ $content['heading'] ?? 'Hizmetler' }}</span></span>
                </h2>
                @if (! empty($content['subheading']))
                    <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                @endif
            </div>
            <span class="section-index">{{ $totalServices }} hizmet</span>
        </div>

        @if ($showChart && $groups->isNotEmpty())
            <div class="bar-chart" data-reveal>
                <p class="bar-chart-title">{{ $content['chart_heading'] ?? 'Hizmet dağılımı' }}</p>
                @foreach ($groups as $group)
                    <div class="bar-row">
                        <span>{{ $group->name }}</span>
                        <span class="bar-track">
                            <span class="bar-fill" style="width: {{ max(6, round($group->services->count() / max(1, $totalServices) * 100)) }}%"></span>
                        </span>
                        <span class="bar-value">{{ $group->services->count() }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($groups->isNotEmpty())
            <div class="service-groups">
                @foreach ($groups as $group)
                    <div class="service-group" data-reveal>
                        <div class="service-group-head">
                            <h3 class="display-sm">{{ $group->name }}</h3>
                            @if ($group->description)
                                <p class="text-muted">{{ $group->description }}</p>
                            @endif
                            <a class="link-arrow" href="{{ $siteBase }}/kategori/{{ $group->slug }}">Kategoriyi görün <span aria-hidden="true">↗</span></a>
                        </div>
                        <div class="category-list">
                            @foreach ($group->services as $service)
                                <a class="category-row category-row--service" href="{{ $siteBase }}/hizmet/{{ $service->slug }}">
                                    <span class="category-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="category-name">{{ $service->name }}</span>
                                    <p class="category-desc">{{ \Illuminate\Support\Str::limit($service->short_description ?: $service->description, 150) }}</p>
                                    <span class="category-arrow" aria-hidden="true">↗</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="category-list">
                @forelse ($services as $service)
                    <a class="category-row" href="{{ $siteBase }}/hizmet/{{ $service->slug }}">
                        <span class="category-num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="category-name">{{ $service->name }}</span>
                        <p class="category-desc">{{ \Illuminate\Support\Str::limit($service->short_description ?: $service->description, 150) }}</p>
                        <span class="category-arrow" aria-hidden="true">↗</span>
                    </a>
                @empty
                    <p class="empty-note">Hizmetler panelden eklendiğinde burada listelenir.</p>
                @endforelse
            </div>
        @endif
    </div>
</section>
