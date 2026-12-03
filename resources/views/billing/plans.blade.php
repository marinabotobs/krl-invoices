@extends('workspace.layout')
@section('title', 'Πακέτα συνδρομής')
@section('workspace')
    <header class="iai-work-head">
        <div><h1>Πακέτα συνδρομής</h1><p>Επιλέξτε το μηνιαίο όριο τιμολογίων που ταιριάζει στην εταιρεία σας.</p></div>
        <a class="iai-work-link" href="{{ route('billing.index') }}">← Χρεώσεις &amp; χρήση</a>
    </header>
    @include('partials.trial-status', ['company' => $company])
    @php
        $vatMode=config('legal.pricing.vat_mode');
        $planData=[
            'csrf'=>csrf_token(), 'hasCurrent'=>$currentPlan !== null, 'hasCompany'=>$company !== null,
            'vat'=>in_array($vatMode, ['included','excluded'], true) ? __('landing.vat_'.$vatMode) : '',
            'plans'=>$plans->map(function ($plan) use ($currentPlan, $company) {
                $active=$currentPlan?->id === $plan->id;
                $action=match(true) {
                    !$company || $active => null,
                    !$currentPlan => 'subscribe',
                    $plan->price > $currentPlan->price => 'upgrade',
                    default => 'downgrade',
                };
                return ['id'=>$plan->id, 'name'=>$plan->name, 'price'=>$plan->formatted_price, 'limit'=>$plan->invoice_limit,
                    'active'=>$active, 'action'=>$action, 'url'=>$action ? route('billing.'.$action) : null];
            })->values()->all(),
        ];
    @endphp
    <div data-invoiceai-plans>
        <script type="application/json">{!! json_encode($planData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <div class="iai-work-panel">
            <ul>@foreach($plans as $plan)<li>{{ $plan->name }} · {{ $plan->formatted_price }} / μήνα · {{ number_el($plan->invoice_limit) }} τιμολόγια</li>@endforeach</ul>
            <noscript>Χρειάζεται JavaScript για να επιλέξετε ή να αλλάξετε το πακέτο.</noscript>
        </div>
    </div>
@stop
