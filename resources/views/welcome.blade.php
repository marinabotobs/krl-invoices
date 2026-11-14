<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.seo-head', ['title' => __('landing.title'), 'description' => __('landing.description')])
    @include('partials.site-assets')
</head>
<body class="obs-site">
    @php
        $legal = config('legal.company');
        $vatMode = config('legal.pricing.vat_mode');
        $plans = \App\Models\Plan::active()->ordered()->get();
        // ERP connectors are a paid add-on set up by OBS on request (not part of any plan).
        // Sales enquiries go to the localized contact page (support/info email + phone).
        $connectorErps = ['Soft1', 'Pylon', 'Galaxy', 'Prosvasis Go', 'Epsilon Smart'];
        $connectorCtaUrl = lroute('legal.contact');
    @endphp

    @include('partials.site-header', ['onHome' => true])

    <main id="main">
        {{-- ===================== HERO ===================== --}}
        <section class="hero" aria-labelledby="hero-title">
            <div class="wrap-wide hero-top">
                <div class="hero-copy">
                    <span class="pill-ai">{{ __('landing.kicker') }}</span>
                    <h1 id="hero-title">{!! __('landing.hero_title') !!}</h1>
                    <p class="lede">{{ __('landing.hero_text') }}</p>
                    <ul class="hero-bullets">
                        @foreach(['chip_formats', 'chip_api', 'chip_monthly'] as $chip)
                            <li><span class="tick">@include('partials.obs-icon', ['name' => 'tick'])</span> {{ __('landing.'.$chip) }}</li>
                        @endforeach
                    </ul>
                    <div class="cta-row">
                        <a href="#pricing" class="btn btn-ai btn-lg">{{ __('landing.cta_plans') }} <span class="arr" aria-hidden="true">→</span></a>
                        <a href="#how-it-works" class="btn btn-ghost btn-lg">{{ __('landing.cta_how') }}</a>
                    </div>
                </div>

                <aside class="buybox" aria-label="{{ __('landing.how_title') }}">
                    <div class="compat-note">
                        <span class="ci">@include('partials.obs-icon', ['name' => 'doc'])</span>
                        <div><b>InvoiceAI</b><small>{{ __('landing.chip_api') }}</small></div>
                    </div>
                    <ol class="iai-flow">
                        <li><span class="iai-flow__ico">@include('partials.obs-icon', ['name' => 'upload'])</span><div><b>{{ __('landing.step1_t') }}</b><small>{{ __('landing.chip_formats') }}</small></div></li>
                        <li><span class="iai-flow__ico iai-flow__ico--ai">@include('partials.obs-icon', ['name' => 'cpu'])</span><div><b>{{ __('landing.step2_t') }}</b><small>{{ __('landing.f1_d') }}</small></div></li>
                        <li><span class="iai-flow__ico">@include('partials.obs-icon', ['name' => 'db'])</span><div><b>{{ __('landing.step3_t') }}</b><small>{{ __('landing.chip_api') }}</small></div></li>
                    </ol>
                    <div class="iai-formats">
                        <span class="iai-formats__lbl">{{ __('landing.formats') }}</span>
                        <span class="fmt">PDF</span><span class="fmt">JPG</span><span class="fmt">PNG</span>
                    </div>
                </aside>
            </div>
        </section>

        {{-- ===================== HOW IT WORKS ===================== --}}
        <section id="how-it-works" class="band" aria-labelledby="how-title">
            <div class="wrap-wide">
                <div class="sec-head reveal">
                    <span class="eyebrow" aria-hidden="true">01</span>
                    <h2 id="how-title" class="h-xl">{{ __('landing.how_title') }}</h2>
                    <p class="lede muted">{{ __('landing.how_sub') }}</p>
                </div>
                <ol class="steps">
                    @foreach([1 => 'upload', 2 => 'cpu', 3 => 'review'] as $n => $icon)
                        <li class="step reveal" style="--d:{{ ($n - 1) * 70 }}ms">
                            <div class="step__top">
                                <span class="step__n" aria-hidden="true">{{ str_pad($n, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="step__ico">@include('partials.obs-icon', ['name' => $icon])</span>
                            </div>
                            <h3>{{ __('landing.step'.$n.'_t') }}</h3>
                            <p>{{ __('landing.step'.$n.'_d') }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        {{-- ===================== INTEGRATIONS (REST API + paid ERP connector add-on) ===================== --}}
        <section id="integrations" class="band soft" aria-labelledby="int-title">
            <div class="wrap-wide">
                <div class="sec-head reveal">
                    <span class="eyebrow" aria-hidden="true">02</span>
                    <h2 id="int-title" class="h-xl">{{ __('landing.int_title') }}</h2>
                    <p class="lede muted">{{ __('landing.int_sub') }}</p>
                </div>
                <div class="iai-int">
                    <div class="card reveal">
                        <ul class="iai-int__list">
                            <li><span class="ico">@include('partials.obs-icon', ['name' => 'code'])</span><span>{{ __('landing.int_1') }}</span></li>
                            <li><span class="ico">@include('partials.obs-icon', ['name' => 'db'])</span><span>{{ __('landing.int_2') }}</span></li>
                            <li><span class="ico">@include('partials.obs-icon', ['name' => 'mail'])</span><span>{{ __('landing.int_3') }} <a href="mailto:{{ $legal['info_email'] }}">{{ $legal['info_email'] }}</a>.</span></li>
                        </ul>
                    </div>
                    <div class="iai-addon reveal" style="--d:80ms" data-connector-addon>
                        <span class="iai-addon__tag">{{ __('landing.addon_tag') }}</span>
                        <p class="iai-addon__title">{{ __('landing.addon_title') }}</p>
                        <ul class="iai-addon__erps" aria-label="ERP">
                            @foreach($connectorErps as $erp)
                                <li>{{ $erp }}</li>
                            @endforeach
                        </ul>
                        <p class="iai-addon__text">{{ __('landing.addon_text') }}</p>
                        <a href="{{ $connectorCtaUrl }}" class="btn btn-light" data-connector-cta>{{ __('landing.addon_cta') }} <span class="arr" aria-hidden="true">→</span></a>
                    </div>
                </div>
            </div>
        </section>

        {{-- ===================== FEATURES ===================== --}}
        <section id="features" class="band" aria-labelledby="feat-title">
            <div class="wrap-wide">
                <div class="sec-head reveal">
                    <span class="eyebrow" aria-hidden="true">03</span>
                    <h2 id="feat-title" class="h-xl">{{ __('landing.feat_title') }}</h2>
                    <p class="lede muted">{{ __('landing.feat_sub') }}</p>
                </div>
                <div class="feat-grid">
                    @foreach([1 => 'sparkle', 2 => 'table', 3 => 'code', 4 => 'layers', 5 => 'building', 6 => 'chart'] as $n => $icon)
                        <div class="feat reveal" style="--d:{{ (($n - 1) % 3) * 60 }}ms">
                            <span class="fi">@include('partials.obs-icon', ['name' => $icon])</span>
                            <h3>{{ __('landing.f'.$n.'_t') }}</h3>
                            <p>{{ __('landing.f'.$n.'_d') }}</p>
                        </div>
                    @endforeach
                </div>
                <p class="iai-note">@include('partials.obs-icon', ['name' => 'info']) <span>{{ __('landing.disclaimer') }}</span></p>
            </div>
        </section>

        {{-- ===================== PRICING ===================== --}}
        <section id="pricing" class="band soft" aria-labelledby="pricing-title">
            <div class="wrap-wide">
                <div class="sec-head center reveal">
                    <span class="eyebrow" aria-hidden="true">04</span>
                    <h2 id="pricing-title" class="h-xl">{{ __('landing.pricing_title') }}</h2>
                    <p class="lede muted">{{ __('landing.pricing_sub') }}</p>
                </div>

                <ul class="iai-plans">
                    @foreach($plans as $plan)
                        <li class="iai-plan {{ $plan->isProfessional() ? 'iai-plan--featured' : '' }} reveal" style="--d:{{ $loop->index * 60 }}ms" data-plan="{{ $plan->slug }}">
                            @if($plan->isProfessional())
                                <span class="iai-plan__badge">{{ __('landing.badge') }}</span>
                            @endif
                            <h3>{{ $plan->name }}</h3>
                            <p class="iai-plan__for">{{ \Illuminate\Support\Facades\Lang::has('landing.blurb_'.$plan->slug) ? __('landing.blurb_'.$plan->slug) : $plan->description }}</p>
                            <p class="iai-plan__price"><b>{{ $plan->formatted_price }}</b><span>{{ __('landing.per_month') }}</span></p>
                            @if(in_array($vatMode, ['included', 'excluded'], true))
                                <p class="iai-plan__vat" data-vat-mode="{{ $vatMode }}">{{ __('landing.vat_'.$vatMode) }}</p>
                            @endif
                            <ul class="iai-plan__list">
                                <li><span class="tick">@include('partials.obs-icon', ['name' => 'tick'])</span> <span>{!! __('landing.pf_limit', ['count' => '<strong>'.e(number_el($plan->invoice_limit)).'</strong>']) !!}</span></li>
                                <li><span class="tick">@include('partials.obs-icon', ['name' => 'tick'])</span> <span>{{ __('landing.pf_ai') }}</span></li>
                                <li><span class="tick">@include('partials.obs-icon', ['name' => 'tick'])</span> <span>{{ __('landing.pf_api') }}</span></li>
                                <li><span class="tick">@include('partials.obs-icon', ['name' => 'tick'])</span> <span>{{ __('landing.pf_support') }}</span></li>
                            </ul>
                            <a href="{{ route('register', ['plan' => $plan->slug]) }}"
                               class="btn {{ $plan->isProfessional() ? 'btn-ai' : 'btn-ghost' }} btn-block">{{ __('landing.choose_plan') }}</a>
                        </li>
                    @endforeach
                </ul>

                <div class="iai-pricing-notes">
                    @if(config('subscription.trial.enabled'))
                        <p class="iai-trial" data-trial-note>
                            <span>{{ __('landing.trial_note', ['days' => (int) config('subscription.trial.days'), 'count' => (int) config('subscription.trial.invoice_limit')]) }}</span>
                            <a href="{{ route('register') }}">{{ __('landing.trial_cta') }}</a>
                        </p>
                    @endif
                    <p class="small">
                        {{ __('landing.pricing_note') }} <a href="{{ lroute('legal.terms') }}">{{ __('landing.terms') }}</a>
                    </p>
                </div>
            </div>
        </section>

        {{-- ===================== FAQ (native details/summary: works without JavaScript) ===================== --}}
        <section id="faq" class="band" aria-labelledby="faq-title">
            <div class="wrap-wide">
                <div class="sec-head center reveal">
                    <span class="eyebrow" aria-hidden="true">05</span>
                    <h2 id="faq-title" class="h-xl">{{ __('landing.faq_title') }}</h2>
                </div>
                <div class="faq-list">
                    @foreach(__('landing.faqs') as [$q, $a])
                        <details class="faq-item">
                            <summary class="faq-q">{{ $q }}</summary>
                            <div class="faq-a">{{ str_replace(':email', $legal['support_email'], $a) }}</div>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===================== FINAL CTA ===================== --}}
        <section class="final-cta" aria-labelledby="final-title">
            <div class="glow" aria-hidden="true"></div>
            <div class="wrap">
                <h2 id="final-title">{{ __('landing.final_title') }}</h2>
                <p>{{ __('landing.final_text') }}</p>
                <div class="cta-row">
                    <a href="{{ route('register') }}" class="btn btn-ai btn-lg">{{ __('landing.final_cta') }} <span class="arr" aria-hidden="true">→</span></a>
                </div>
                <p class="final-q">{{ __('landing.final_q') }} <a href="mailto:{{ $legal['info_email'] }}">{{ $legal['info_email'] }}</a></p>
            </div>
        </section>
    </main>

    @include('partials.site-footer', ['onHome' => true])

    @include('partials.site-scripts')
</body>
</html>
