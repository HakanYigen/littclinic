@extends('site.layout')

@section('content')
    @if ($banners->isNotEmpty())
        <div class="container" style="padding-top: 96px">
            <div class="banner-strip">
                @foreach ($banners as $banner)
                    @if ($banner->image)
                        <a href="{{ $banner->link_url ?: '#' }}">
                            <img src="{{ $banner->image->url() }}" alt="{{ $banner->image->alt_text ?? $banner->title }}" loading="lazy">
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    @forelse ($page->sections as $section)
        @if (view()->exists('site.sections.'.$section->type))
            @include('site.sections.'.$section->type, ['content' => $section->content ?? []])
        @endif
    @empty
        <section class="page-hero">
            <div class="container">
                <h1 class="display-lg">{{ $page->title }}</h1>
                <p class="lede">Bu sayfanın içeriği yönetim panelinden eklenecektir.</p>
            </div>
        </section>
    @endforelse
@endsection
