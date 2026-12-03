{{--
    Public site header (home, legal and contact pages), OBS style.
    $onHome = true keeps the section links as in-page anchors.
--}}
@php
    $homeAnchor = fn (string $id) => (($onHome ?? false) ? '' : lroute('home')).'#'.$id;
@endphp
<a href="#main" class="skip-link">{{ __('landing.skip') }}</a>
<header class="topbar">
    <div class="wrap-wide topbar-row">
        @include('partials.brand-lockup')

        <nav class="topbar-quick" aria-label="{{ __('landing.nav_main') }}">
            <a href="{{ $homeAnchor('how-it-works') }}" class="tq">{{ __('landing.cta_how') }}</a>
            <a href="{{ $homeAnchor('pricing') }}" class="tq">{{ __('landing.footer_pricing') }}</a>
            <a href="{{ $homeAnchor('faq') }}" class="tq">{{ __('landing.faq_title') }}</a>
        </nav>

        <div class="topbar-actions">
            @include('partials.lang-switch', ['class' => 'topbar-lang', 'short' => true])
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-ghost btn-sm topbar-login">{{ __('landing.nav_dashboard') }}</a>
                <a href="{{ route('dashboard') }}" class="icon-btn" aria-label="{{ __('landing.nav_dashboard') }}">@include('partials.obs-icon', ['name' => 'user'])</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm topbar-login">{{ __('landing.nav_login') }}</a>
                <a href="{{ route('login') }}" class="icon-btn" aria-label="{{ __('landing.nav_login') }}">@include('partials.obs-icon', ['name' => 'user'])</a>
                <a href="{{ route('register') }}" class="btn btn-ai btn-sm topbar-cta">{{ __('landing.nav_register') }}</a>
            @endauth
        </div>
    </div>
</header>
