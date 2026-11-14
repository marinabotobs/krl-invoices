<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.seo-head', [
        'title' => trim($__env->yieldContent('title')).' | InvoiceAI',
        'description' => trim($__env->yieldContent('description')) ?: 'InvoiceAI · OBS Technologies',
    ])
    @include('partials.site-assets')
</head>
<body class="obs-site">
    @include('partials.site-header')

    <div class="legal-band">
        <div class="wrap">
            <main id="main" class="legal">
                @yield('content')
            </main>
        </div>
    </div>

    @include('partials.site-footer')
</body>
</html>
