@extends('workspace.layout')
@section('title', 'Χρεώσεις & χρήση')
@section('workspace')
    @php
        $vatMode = config('legal.pricing.vat_mode');
        $planStatus = $subscription ? match (true) {
            $subscription->isCanceled() && !$subscription->hasEnded() => 'Σε ακύρωση',
            $subscription->isActive() => 'Ενεργή',
            $subscription->isPastDue() => 'Ληξιπρόθεσμη',
            $subscription->isCanceled() => 'Ακυρωμένη',
            default => match ($subscription->status) {
                'unpaid' => 'Απλήρωτη', 'trialing' => 'Δοκιμαστική περίοδος',
                'incomplete', 'incomplete_expired' => 'Μη ολοκληρωμένη', 'paused' => 'Σε παύση',
                default => 'Σε αναμονή',
            },
        } : null;
        $billingData = [
            'csrf'=>csrf_token(), 'plansUrl'=>route('billing.plans'), 'historyUrl'=>route('billing.invoices'),
            'portalUrl'=>$subscription ? route('billing.portal') : null,
            'cancelUrl'=>$subscription && $subscription->isActive() && !$subscription->isCanceled() ? route('billing.cancel') : null,
            'resumeUrl'=>$subscription && $subscription->isCanceled() && !$subscription->hasEnded() ? route('billing.resume') : null,
            'plan'=>$plan ? ['name'=>$plan->name, 'price'=>$plan->formatted_price] : null,
            'vat'=>in_array($vatMode, ['included', 'excluded'], true) ? __('landing.vat_'.$vatMode) : '',
            'status'=>$planStatus, 'periodEnd'=>$subscription ? date_el($subscription->current_period_end) : null,
            'usage'=>$plan ? $usage : null,
        ];
    @endphp
    <header class="iai-work-head">
        <div><h1>Χρεώσεις &amp; χρήση</h1><p>Το πακέτο, η κατανάλωση και οι πληρωμές της εταιρείας σας.</p></div>
        @if($billingData['portalUrl'])<a class="iai-work-secondary" href="{{ $billingData['portalUrl'] }}">Πύλη Stripe</a>@endif
    </header>
    @include('partials.trial-status', ['company' => $company])
    <div data-invoiceai-billing>
        <script type="application/json">{!! json_encode($billingData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <div class="iai-work-panel"><a class="iai-work-link" href="{{ route('billing.plans') }}">Προβολή πακέτων</a> · <a class="iai-work-link" href="{{ route('billing.invoices') }}">Ιστορικό πληρωμών</a>@if($subscription) · <a class="iai-work-link" href="{{ route('billing.portal') }}">Πύλη Stripe</a>@endif</div>
    </div>
@stop
