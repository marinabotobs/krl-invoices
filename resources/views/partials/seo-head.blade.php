{{--
    Localized <title>, description, canonical and reciprocal hreflang for public pages.
    Usage: @include('partials.seo-head', ['title' => ..., 'description' => ...])
--}}
@php
    $alternates = \App\Support\PublicSeo::variants();
    $canonical = $alternates[app()->getLocale()] ?? \App\Support\PublicSeo::url('home');
    $socialImage = \App\Support\PublicSeo::asset('images/invoiceai-social.jpg');
@endphp
<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
@if($alternates)
<link rel="alternate" hreflang="el" href="{{ $alternates['el'] }}">
<link rel="alternate" hreflang="en" href="{{ $alternates['en'] }}">
<link rel="alternate" hreflang="x-default" href="{{ $alternates['el'] }}">
@endif
<meta property="og:type" content="website">
<meta property="og:site_name" content="InvoiceAI">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'el_GR' }}">
<meta property="og:locale:alternate" content="{{ app()->getLocale() === 'en' ? 'el_GR' : 'en_US' }}">
<meta property="og:image" content="{{ $socialImage }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="InvoiceAI by OBS Technologies">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $socialImage }}">
