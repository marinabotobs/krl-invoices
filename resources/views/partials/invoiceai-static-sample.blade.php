<div class="iai-preview iai-static-sample">
    <div class="iai-windowbar"><strong>{{ __('landing.proof_document') }}</strong><span class="iai-chip">DEMO-1042</span></div>
    <dl class="iai-static-values">
        <div><dt>{{ __('landing.proof_issuer') }}</dt><dd>Northstar Studio</dd></div>
        <div><dt>{{ __('landing.proof_net') }}</dt><dd>{{ app()->getLocale() === 'el' ? '300,00 €' : '€300.00' }}</dd></div>
        <div><dt>{{ __('landing.proof_vat') }}</dt><dd>{{ app()->getLocale() === 'el' ? '72,00 €' : '€72.00' }}</dd></div>
        <div><dt>{{ __('landing.proof_total') }}</dt><dd>{{ app()->getLocale() === 'el' ? '372,00 €' : '€372.00' }}</dd></div>
    </dl>
</div>
