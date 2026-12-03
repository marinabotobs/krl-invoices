<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @include('partials.seo-head', ['title' => __('landing.sample_label').' | InvoiceAI', 'description' => __('landing.sample_lead')])
    @include('partials.site-assets')
    @include('partials.invoiceai-assets')
</head>
<body class="obs-site invoiceai-v2">
    @include('partials.site-header')
    <main id="main" class="wrap-wide iai-demo-page">
        <a class="iai-back" href="{{ lroute('home') }}">← InvoiceAI</a>
        <div class="iai-demo-heading">
            <span class="iai-eyecap">INVOICEAI / DEMO</span>
            <h1>{{ __('landing.sample_label') }}</h1>
            <p>{{ __('landing.sample_lead') }}</p>
        </div>
        <div data-invoiceai-demo data-locale="{{ app()->getLocale() }}" data-expanded="true">
            <noscript><p>{{ __('landing.proof_nojs') }}</p></noscript>
            @include('partials.invoiceai-static-sample')
        </div>
    </main>
    @include('partials.site-footer')
</body>
</html>
