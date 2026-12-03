@extends('workspace.layout')
@section('title', 'Ρυθμίσεις Stripe')
@section('css')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-admin-directory.css') }}?v={{ @filemtime(public_path('css/invoiceai-admin-directory.css')) ?: '1' }}">
@endsection
@section('workspace')
    <div data-invoiceai-stripe-settings>
        <script type="application/json">{!! json_encode($state + [
            'csrf' => csrf_token(),
            'errors' => $errors->all(),
            'links' => [
                'save' => route('admin.stripe.save-credentials'), 'test' => route('admin.stripe.test'),
                'disconnect' => route('admin.stripe.disconnect'), 'plans' => route('admin.stripe.plans'),
                'oauth' => config('services.stripe.client_id') ? route('admin.stripe.connect') : null,
                'webhook' => route('webhooks.stripe'),
            ],
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <noscript>Χρειάζεται JavaScript για τις ρυθμίσεις Stripe.</noscript>
    </div>
@endsection
