@if (is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
    @viteReactRefresh
    @vite('resources/js/invoiceai/index.jsx')
@else
    <link rel="stylesheet" href="{{ asset('css/invoiceai-v2.css') }}">
@endif
