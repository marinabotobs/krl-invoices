{{-- OBS design assets for the public pages (local only: no third-party font or CSS requests). --}}
@php
    $obsCssVersion = static fn (string $file) => @filemtime(public_path($file)) ?: '1';
@endphp
<meta name="theme-color" content="#1571B8">
<link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
<link rel="preload" href="{{ asset('fonts/obs/commissioner-800-greek.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="{{ asset('fonts/obs/commissioner-400-greek.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/obs-base.css') }}?v={{ $obsCssVersion('css/obs-base.css') }}">
<link rel="stylesheet" href="{{ asset('css/obs-site.css') }}?v={{ $obsCssVersion('css/obs-site.css') }}">
<script>document.documentElement.classList.add('js');</script>
