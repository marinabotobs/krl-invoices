{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach($pairs as $pair)
    @foreach($pair as $url)
    <url>
        <loc>{{ $url }}</loc>
        <xhtml:link rel="alternate" hreflang="el" href="{{ $pair['el'] }}"/>
        <xhtml:link rel="alternate" hreflang="en" href="{{ $pair['en'] }}"/>
        <xhtml:link rel="alternate" hreflang="x-default" href="{{ $pair['el'] }}"/>
    </url>
    @endforeach
@endforeach
</urlset>
