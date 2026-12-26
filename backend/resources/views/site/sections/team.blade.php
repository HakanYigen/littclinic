@php
    $disciplines = $content['disciplines'] ?? [];
    $members = collect($content['members'] ?? [])->filter(fn ($member) => ! empty($member['name']));
    $siteBase = url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/');
@endphp

<section class="section" id="ekip" data-tone="ivory">
    <div class="container">
        <div class="section-head">
            <div>
                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif
                <h2 class="display-md" data-line>
                    <span class="line-mask"><span>{{ $content['heading'] ?? 'Ekibimiz' }}</span></span>
                </h2>
                @if (! empty($content['subheading']))
                    <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                @endif
            </div>
            <a class="link-arrow" href="{{ $siteBase }}/ekip" data-reveal>Ekibi tanıyın <span aria-hidden="true">↗</span></a>
        </div>

        @if ($members->isNotEmpty())
            <div class="team-grid" data-stagger>
                @foreach ($members as $member)
                    <article class="team-card" data-reveal>
                        @if (! empty($member['photo']))
                            <img class="team-photo" src="{{ $member['photo'] }}" alt="{{ $member['name'] }}" loading="lazy" width="480" height="600">
                        @endif
                        <h3>{{ $member['name'] }}</h3>
                        @if (! empty($member['title']))<p>{{ $member['title'] }}</p>@endif
                        @if (! empty($member['bio']))<p>{{ $member['bio'] }}</p>@endif
                    </article>
                @endforeach
            </div>
        @else
            <div class="team-grid" data-stagger>
                @foreach ($disciplines as $discipline)
                    <article class="team-card" data-reveal>
                        <span class="tag">Uzmanlık</span>
                        <h3 style="margin-top: 18px">{{ $discipline['name'] ?? '' }}</h3>
                        @if (! empty($discipline['description']))
                            <p>{{ $discipline['description'] }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
