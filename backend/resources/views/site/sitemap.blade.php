<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($urls as $item)
    <url>
        <loc>{{ $item['url'] }}</loc>
        @if (! empty($item['updated_at']))
            <lastmod>{{ $item['updated_at'] }}</lastmod>
        @endif
        <changefreq>monthly</changefreq>
        <priority>{{ str_contains($item['url'], '/hizmet/') ? '0.7' : '0.8' }}</priority>
    </url>
@endforeach
</urlset>
