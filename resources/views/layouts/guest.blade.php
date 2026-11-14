<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>InvoiceAI</title>


        <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
        <link rel="stylesheet" href="{{ asset('css/obs-base.css') }}?v={{ @filemtime(public_path('css/obs-base.css')) ?: '1' }}">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-obs-ink antialiased bg-obs-paper">
        @hasSection('content')
            @yield('content')
        @else
            <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-obs-paper">
                <div>
                    @include('partials.brand-lockup')
                </div>

                <div class="w-full sm:max-w-md mt-6 px-6 py-5 bg-white border border-obs-line shadow-md overflow-hidden sm:rounded-[22px]">
                    {{ $slot }}
                </div>
            </div>
        @endif
        @include('partials.legal-links', ['variant' => 'auth'])
    </body>
</html>
