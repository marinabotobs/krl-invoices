@extends('workspace.layout')
@section('title', 'Επισκόπηση')
@section('workspace')
    @include('partials.trial-status', ['company' => current_company()])
    <div data-invoiceai-workspace>
        <script type="application/json">{!! json_encode($workspace, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <noscript><h1>Επισκόπηση</h1><a href="{{ route('invoices.index') }}">Προβολή τιμολογίων</a></noscript>
    </div>
@stop
