<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | InvoiceAI</title>
    @include('partials.site-assets')
    <link rel="stylesheet" href="{{ asset('css/obs-app.css') }}">
    @include('partials.invoiceai-assets')
</head>
<body class="iai-app">
    <a class="skip-link" href="#main">Στο περιεχόμενο</a>
    <div class="iai-app-shell">
        <aside class="iai-app-nav">
            @include('partials.brand-lockup', ['size' => 'sm'])
            <nav aria-label="Χώρος εργασίας">
                @foreach (['dashboard' => 'Επισκόπηση', 'invoices.index' => 'Τιμολόγια', 'invoices.create' => 'Μεταφόρτωση', 'api.documentation' => 'Τεκμηρίωση API', 'api.tokens.index' => 'API tokens', 'billing.index' => 'Χρεώσεις & χρήση', 'company.settings' => 'Εταιρεία', 'company.whatsapp' => 'WhatsApp', 'profile.edit' => 'Προφίλ'] as $name => $label)
                    <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @if (auth()->user()->company_id && auth()->user()->isAdmin())
                    <a href="{{ route('company.softone') }}" @if(request()->routeIs('company.softone')) aria-current="page" @endif>SoftOne</a>
                @endif
                @if (auth()->user()->is_super_admin)
                    <a href="{{ route('admin.companies.index') }}">Διαχείριση</a>
                @endif
            </nav>
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Αποσύνδεση</button></form>
        </aside>
        <main class="iai-app-main" id="main">
            @if(session('error'))<p class="iai-alert" role="alert">{{ session('error') }}</p>@endif
            @if(session('success'))<p class="iai-alert iai-alert--ok" role="status">{{ session('success') }}</p>@endif
            @yield('workspace')
        </main>
    </div>
</body>
</html>
