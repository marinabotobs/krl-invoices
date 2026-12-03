<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>@yield('title') | InvoiceAI</title>
    @if(View::hasSection('compat'))
        <link rel="stylesheet" href="{{ asset('vendor/adminlte/dist/css/adminlte.min.css') }}">
        <link rel="stylesheet" href="{{ asset('vendor/fontawesome-free/css/all.min.css') }}">
    @endif
    @include('partials.site-assets')
    <link rel="stylesheet" href="{{ asset('css/obs-app.css') }}">
    @include('partials.invoiceai-assets')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-workspace.css') }}?v={{ @filemtime(public_path('css/invoiceai-workspace.css')) ?: '1' }}">
    @yield('css')
</head>
<body class="iai-app">
    <a class="skip-link" href="#main">Στο περιεχόμενο</a>
    <div class="iai-app-shell">
        <aside class="iai-app-nav">
            @include('partials.brand-lockup', ['variant' => 'light', 'size' => 'sm'])
            @include('workspace.navigation')
        </aside>
        <main class="iai-app-main" id="main" tabindex="-1">
            @unless(View::hasSection('own-flashes'))
                @foreach(['error', 'success', 'warning', 'info'] as $kind)
                    @if(session($kind))<p class="iai-alert iai-alert--{{ $kind === 'success' ? 'ok' : $kind }}" role="{{ $kind === 'error' ? 'alert' : 'status' }}">{{ session($kind) }}</p>@endif
                @endforeach
            @endunless
            @yield('workspace')
        </main>
    </div>
    @if(View::hasSection('compat'))
        <script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
        <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    @endif
    @yield('js')
</body>
</html>
