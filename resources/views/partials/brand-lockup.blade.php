{{--
    «InvoiceAI by OBS Technologies» lockup (styles: public/css/obs-base.css, .iai-lockup).
    $variant: 'dark' = dark text on light backgrounds (default) | 'light' = white text on dark backgrounds
    $size: '' | 'sm'
--}}
@php
    $lockupCompany = config('legal.company');
    $lockupClasses = 'iai-lockup'
        .(($variant ?? 'dark') === 'light' ? ' iai-lockup--light' : '')
        .(($size ?? '') === 'sm' ? ' iai-lockup--sm' : '');
@endphp
<span class="{{ $lockupClasses }}">
    <a href="{{ lroute('home') }}" class="iai-lockup__product">
        <img src="{{ asset('images/invoiceai-mark.svg') }}" alt="" class="iai-lockup__mark" width="32" height="32">
        <span class="iai-word">Invoice<b>AI</b></span>
    </a>
    <span class="iai-lockup__sep" aria-hidden="true"></span>
    <a href="{{ $lockupCompany['website'] }}" class="iai-lockup__obs" rel="noopener" target="_blank">
        <span class="iai-lockup__by">{{ __('landing.footer_by') }}</span>
        <img src="{{ asset('images/obs/obs-logo.png') }}" alt="{{ $lockupCompany['brand'] }}" width="74" height="34">
    </a>
</span>
