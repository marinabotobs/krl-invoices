{{--
    Public site footer, OBS style. Company facts come only from config('legal.company').
    $onHome = true keeps the section links as in-page anchors.
--}}
@php
    $legal = config('legal.company');
    $isEn = app()->getLocale() === 'en';
    $homeAnchor = fn (string $id) => (($onHome ?? false) ? '' : lroute('home')).'#'.$id;
@endphp
<footer class="site-footer">
    <div class="wrap-wide">
        <div class="footer-top">
            <div class="foot-brand">
                @include('partials.brand-lockup', ['variant' => 'light'])
                <p class="foot-about">{{ __('landing.footer_about') }}<br>
                    InvoiceAI {{ __('landing.footer_by') }} <a href="{{ $legal['website'] }}" rel="noopener" target="_blank">{{ $legal['brand'] }}</a></p>
                <div class="foot-contact">
                    <div class="fc">@include('partials.obs-icon', ['name' => 'building-2']) <span>{{ $legal['name'] }}</span></div>
                    <div class="fc">@include('partials.obs-icon', ['name' => 'pin']) <span>{{ $legal['address'] }}{{ $isEn ? ', Greece' : '' }}</span></div>
                    <div class="fc">@include('partials.obs-icon', ['name' => 'phone']) <a href="tel:{{ preg_replace('/\s+/', '', $legal['phone']) }}">{{ $legal['phone'] }}</a></div>
                    <div class="fc">@include('partials.obs-icon', ['name' => 'mail']) <a href="mailto:{{ $legal['info_email'] }}">{{ $legal['info_email'] }}</a></div>
                </div>
            </div>

            <nav aria-labelledby="foot-service">
                <h2 id="foot-service">{{ __('landing.footer_service') }}</h2>
                <ul class="foot-links">
                    <li><a href="{{ $homeAnchor('how-it-works') }}">{{ __('landing.cta_how') }}</a></li>
                    <li><a href="{{ $homeAnchor('pricing') }}">{{ __('landing.footer_pricing') }}</a></li>
                    <li><a href="{{ $homeAnchor('faq') }}">{{ __('landing.faq_title') }}</a></li>
                    @auth
                        <li><a href="{{ route('api.documentation') }}">{{ __('landing.footer_api') }}</a></li>
                        <li><a href="{{ route('dashboard') }}">{{ __('landing.nav_dashboard') }}</a></li>
                    @else
                        <li><a href="{{ route('login') }}">{{ __('landing.nav_login') }}</a></li>
                        <li><a href="{{ route('register') }}">{{ __('landing.nav_register') }}</a></li>
                    @endauth
                </ul>
            </nav>

            <nav aria-labelledby="foot-legal">
                <h2 id="foot-legal">{{ __('landing.footer_legal') }}</h2>
                <ul class="foot-links">
                    <li><a href="{{ lroute('legal.terms') }}">{{ __('landing.terms') }}</a></li>
                    <li><a href="{{ lroute('legal.privacy') }}">{{ __('landing.privacy') }}</a></li>
                    <li><a href="{{ lroute('legal.cookies') }}">{{ __('landing.cookies') }}</a></li>
                </ul>
            </nav>

            <nav aria-labelledby="foot-contact">
                <h2 id="foot-contact">{{ __('landing.footer_contact') }}</h2>
                <ul class="foot-links">
                    <li><a href="mailto:{{ $legal['support_email'] }}">{{ $legal['support_email'] }}</a></li>
                    <li><a href="mailto:{{ $legal['info_email'] }}">{{ $legal['info_email'] }}</a></li>
                    <li><a href="{{ lroute('legal.contact') }}">{{ __('landing.footer_company') }}</a></li>
                    <li>@include('partials.lang-switch')</li>
                </ul>
            </nav>
        </div>

        <div class="footer-bottom">
            <span>&copy; {{ date('Y') }} InvoiceAI {{ __('landing.footer_by') }} <a href="{{ $legal['website'] }}" rel="noopener" target="_blank">{{ $legal['brand'] }}</a>
                · {{ $legal['name'] }} · {{ __('landing.vat_label') }} {{ $isEn ? $legal['vat_eu'] : $legal['vat'] }} · {{ __('landing.gemi_label') }} {{ $legal['gemi'] }}</span>
        </div>
    </div>
</footer>
