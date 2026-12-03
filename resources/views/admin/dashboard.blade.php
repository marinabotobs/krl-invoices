@extends('workspace.layout')
@section('title', 'Επισκόπηση διαχείρισης')
@section('css')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-admin-directory.css') }}?v={{ @filemtime(public_path('css/invoiceai-admin-directory.css')) ?: '1' }}">
@endsection
@section('workspace')
    <div data-invoiceai-admin>
        <script type="application/json">{!! json_encode([
            'view' => 'overview',
            'companies' => $companyCount, 'active' => $activeCompanies, 'users' => $userCount,
            'links' => ['companies' => route('admin.companies.index'), 'users' => route('admin.users.index'), 'stripe' => route('admin.stripe.setup')],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
        <article class="iai-directory">
            <header class="iai-directory-heading"><div><h1>Επισκόπηση διαχείρισης</h1><p>Διαχείριση πλατφόρμας InvoiceAI.</p></div></header>
            <section class="iai-directory-panel">
                <p><a href="{{ route('admin.companies.index') }}">Εταιρείες ({{ number_el($companyCount) }})</a></p>
                <p><a href="{{ route('admin.users.index') }}">Χρήστες ({{ number_el($userCount) }})</a></p>
                <p><a href="{{ route('admin.stripe.setup') }}">Ρυθμίσεις Stripe</a></p>
            </section>
        </article>
    </div>
@endsection
