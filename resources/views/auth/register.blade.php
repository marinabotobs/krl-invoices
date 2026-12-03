<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Εγγραφή') }} - InvoiceAI</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/obs-base.css') }}?v={{ @filemtime(public_path('css/obs-base.css')) ?: '1' }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased bg-obs-paper">
    <div class="min-h-screen flex">
        <!-- Left side - Branding -->
        <div class="hidden md:flex md:w-2/5 lg:w-2/5 obs-auth-panel p-8 lg:p-12 flex-col justify-between relative overflow-hidden">

            <!-- Logo -->
            <div class="relative z-10">
                @include('partials.brand-lockup', ['variant' => 'light'])
            </div>
            
            <!-- Hero Illustration - Dashboard mockup -->
            <div class="relative z-10 flex-1 flex items-center justify-center py-6">
                <svg class="w-full max-w-xs" viewBox="0 0 320 240" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <!-- Browser window -->
                    <rect x="20" y="20" width="280" height="200" rx="8" fill="white" fill-opacity="0.95"/>
                    
                    <!-- Browser header -->
                    <rect x="20" y="20" width="280" height="30" rx="8" fill="#F3F4F6"/>
                    <rect x="20" y="42" width="280" height="8" fill="#F3F4F6"/>
                    <circle cx="35" cy="35" r="4" fill="#C3CFDC"/>
                    <circle cx="50" cy="35" r="4" fill="#57D0B8"/>
                    <circle cx="65" cy="35" r="4" fill="#9FE0C9"/>
                    
                    <!-- Sidebar -->
                    <rect x="20" y="50" width="60" height="170" fill="#F6F8FB"/>
                    <rect x="30" y="65" width="40" height="6" rx="2" fill="#57ABE0"/>
                    <rect x="30" y="85" width="35" height="4" rx="1" fill="#C3CFDC"/>
                    <rect x="30" y="100" width="38" height="4" rx="1" fill="#C3CFDC"/>
                    <rect x="30" y="115" width="32" height="4" rx="1" fill="#C3CFDC"/>
                    <rect x="30" y="130" width="36" height="4" rx="1" fill="#1571B8"/>
                    
                    <!-- Main content area -->
                    <!-- Stats cards -->
                    <rect x="90" y="60" width="60" height="40" rx="4" fill="#F6F8FB"/>
                    <rect x="160" y="60" width="60" height="40" rx="4" fill="#E3F4F1"/>
                    <rect x="230" y="60" width="60" height="40" rx="4" fill="#E7F1FA"/>
                    
                    <rect x="98" y="70" width="30" height="6" rx="2" fill="#1571B8"/>
                    <rect x="98" y="82" width="44" height="4" rx="1" fill="#57ABE0"/>
                    
                    <rect x="168" y="70" width="30" height="6" rx="2" fill="#0E9488"/>
                    <rect x="168" y="82" width="44" height="4" rx="1" fill="#9FE0C9"/>
                    
                    <rect x="238" y="70" width="30" height="6" rx="2" fill="#1A8FB4"/>
                    <rect x="238" y="82" width="44" height="4" rx="1" fill="#57D0B8"/>
                    
                    <!-- Table -->
                    <rect x="90" y="115" width="200" height="95" rx="4" fill="white" stroke="#E5E7EB" stroke-width="1"/>
                    <rect x="90" y="115" width="200" height="20" rx="4" fill="#F9FAFB"/>
                    <rect x="100" y="122" width="40" height="4" rx="1" fill="#9CA3AF"/>
                    <rect x="160" y="122" width="30" height="4" rx="1" fill="#9CA3AF"/>
                    <rect x="220" y="122" width="50" height="4" rx="1" fill="#9CA3AF"/>
                    
                    <!-- Table rows -->
                    <rect x="100" y="145" width="50" height="4" rx="1" fill="#D1D5DB"/>
                    <rect x="160" y="145" width="35" height="4" rx="1" fill="#D1D5DB"/>
                    <rect x="220" y="143" width="40" height="8" rx="2" fill="#E3F4F1"/>
                    
                    <rect x="100" y="165" width="45" height="4" rx="1" fill="#D1D5DB"/>
                    <rect x="160" y="165" width="40" height="4" rx="1" fill="#D1D5DB"/>
                    <rect x="220" y="163" width="40" height="8" rx="2" fill="#E7F1FA"/>
                    
                    <rect x="100" y="185" width="55" height="4" rx="1" fill="#D1D5DB"/>
                    <rect x="160" y="185" width="30" height="4" rx="1" fill="#D1D5DB"/>
                    <rect x="220" y="183" width="40" height="8" rx="2" fill="#E3F4F1"/>
                    
                    <!-- Decorative elements -->
                    <circle cx="15" cy="100" r="3" fill="#57D0B8"/>
                    <circle cx="310" cy="180" r="2" fill="#57ABE0"/>
                    <circle cx="305" cy="40" r="3" fill="#0E9488"/>
                </svg>
            </div>
            
            <!-- Features list -->
            <div class="relative z-10 space-y-3">
                <h3 class="text-white font-semibold mb-4">{{ __('Τι περιλαμβάνει') }}</h3>
                <div class="flex items-center space-x-3 text-white/90">
                    <svg class="w-5 h-5 text-[#57d0b8] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span class="text-sm">{{ __('Εξαγωγή στοιχείων τιμολογίων με τεχνητή νοημοσύνη') }}</span>
                </div>
                <div class="flex items-center space-x-3 text-white/90">
                    <svg class="w-5 h-5 text-[#57d0b8] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span class="text-sm">{{ __('REST API για σύνδεση με δικά σας συστήματα') }}</span>
                </div>
                <div class="flex items-center space-x-3 text-white/90">
                    <svg class="w-5 h-5 text-[#57d0b8] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span class="text-sm">{{ __('Μηνιαία συνδρομή μέσω Stripe, ακύρωση από τον λογαριασμό σας') }}</span>
                </div>
                @if(config('subscription.trial.enabled'))
                <div class="flex items-center space-x-3 text-white/90">
                    <svg class="w-5 h-5 text-[#57d0b8] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span class="text-sm">{{ __('Δωρεάν δοκιμή :days ημερών για έως :count τιμολόγια, χωρίς κάρτα', ['days' => (int) config('subscription.trial.days'), 'count' => number_el((int) config('subscription.trial.invoice_limit'))]) }}</span>
                </div>
                @endif
            </div>
            
            <p class="relative z-10 text-[#9fb0c0] text-sm mt-6">&copy; {{ date('Y') }} InvoiceAI · {{ config('legal.company.name') }}</p>
        </div>

        <!-- Right side - Register Form -->
        <div class="w-full md:w-3/5 lg:w-3/5 flex items-center justify-center p-4 sm:p-6 lg:p-12">
            <div class="w-full max-w-lg">
                <!-- Mobile logo -->
                <div class="md:hidden text-center mb-6">
                    @include('partials.brand-lockup')
                </div>

                <div class="bg-white rounded-[22px] border border-obs-line shadow-[0_2px_6px_-2px_rgba(12,28,46,.08),0_32px_64px_-24px_rgba(12,28,46,.22)] p-5 sm:p-6 lg:p-8">
                    <div class="text-center mb-6">
                        <h2 class="text-[28px] leading-tight font-extrabold tracking-tight text-obs-ink">{{ __('Δημιουργία λογαριασμού') }}</h2>
                        <p class="text-gray-500 mt-2">{{ config('subscription.trial.enabled') ? __('Ξεκινήστε δωρεάν δοκιμή χωρίς κάρτα ή επιλέξτε πακέτο συνδρομής.') : __('Συμπληρώστε τα στοιχεία σας και επιλέξτε πακέτο. Η πληρωμή ολοκληρώνεται στο επόμενο βήμα μέσω Stripe.') }}</p>
                    </div>

                    <form method="POST" action="{{ route('register') }}" class="space-y-4">
                        @csrf

                        <div>
                            <label for="workspace_type" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Τύπος λογαριασμού') }}</label>
                            <select id="workspace_type" name="workspace_type" required
                                @error('workspace_type') aria-invalid="true" aria-describedby="workspace-type-error" @enderror
                                class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('workspace_type') border-red-500 @enderror">
                                <option value="business" @selected(old('workspace_type', 'business') !== 'accounting')>{{ __('Επιχείρηση') }}</option>
                                <option value="accounting" @selected(old('workspace_type') === 'accounting')>{{ __('Λογιστικό γραφείο') }}</option>
                            </select>
                            @error('workspace_type')
                                <p id="workspace-type-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        @php
                            $registryMode = app(\App\Services\Aade\RegistrationLookup::class)->mode() === 'demo';
                        @endphp
                        <div data-registration-vat @if($registryMode) data-lookup-url="{{ route('register.afm.lookup') }}" @endif>
                            <label for="vat_number" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('ΑΦΜ επιχείρησης') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                            <div class="flex flex-wrap gap-2">
                                <input id="vat_number" name="vat_number" value="{{ old('vat_number') }}" inputmode="numeric" maxlength="24" autocomplete="off" required placeholder="{{ __('9 ψηφία') }}"
                                    aria-describedby="registration-vat-info registration-vat-status @error('vat_number') registration-vat-error @enderror"
                                    @error('vat_number') aria-invalid="true" @enderror
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2">
                            </div>
                            @error('vat_number')<p id="registration-vat-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            @if($registryMode)
                                <p id="registration-vat-info" class="mt-1 text-sm text-gray-600">{{ __('Πληκτρολογήστε 000000012 για αυτόματη συμπλήρωση δοκιμαστικών στοιχείων, χωρίς κλήση στην ΑΑΔΕ.') }}</p>
                            @else
                                <p id="registration-vat-info" class="mt-1 text-sm text-gray-600">{{ __('Η αναζήτηση στην ΑΑΔΕ δεν είναι ενεργή. Μπορείτε να συμπληρώσετε τα στοιχεία σας χειροκίνητα.') }}</p>
                            @endif
                            <p id="registration-vat-status" data-vat-status class="mt-1 text-sm text-obs-ink" role="status" aria-live="polite"></p>
                        </div>

                        <!-- Company & Name Row -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <!-- Company Name -->
                            <div>
                                <label for="company_name" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Επωνυμία εταιρείας') }}</label>
                                <input type="text" id="company_name" name="company_name" value="{{ old('company_name') }}" required
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('company_name') border-red-500 @enderror"
                                    placeholder="{{ __('π.χ. Εταιρεία Α.Ε.') }}">
                                @error('company_name')
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Full Name -->
                            <div>
                                <label for="name" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Ονοματεπώνυμο') }}</label>
                                <input type="text" id="name" name="name" value="{{ old('name') }}" required
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('name') border-red-500 @enderror"
                                    placeholder="{{ __('π.χ. Γιώργος Παπαδόπουλος') }}">
                                @error('name')
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div>
                            <label for="company_address" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Διεύθυνση επιχείρησης (προαιρετική)') }}</label>
                            <input id="company_address" name="company_address" value="{{ old('company_address') }}" maxlength="255" autocomplete="street-address"
                                class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2">
                            @error('company_address')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label for="activity_code" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Κύριος ΚΑΔ (προαιρετικός)') }}</label>
                                <input id="activity_code" name="activity_code" value="{{ old('activity_code') }}" inputmode="numeric" pattern="[0-9]{2,8}" maxlength="8"
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2">
                                @error('activity_code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="activity" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Κύρια δραστηριότητα (προαιρετική)') }}</label>
                                <input id="activity" name="activity" value="{{ old('activity') }}" maxlength="255"
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2">
                                @error('activity')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <!-- Email -->
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" required
                                class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('email') border-red-500 @enderror"
                                placeholder="you@company.com">
                            @error('email')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Password Row -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <!-- Password -->
                            <div>
                                <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Κωδικός πρόσβασης') }}</label>
                                <input type="password" id="password" name="password" required
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('password') border-red-500 @enderror"
                                    placeholder="••••••••">
                                @error('password')
                                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Confirm Password -->
                            <div>
                                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1.5">{{ __('Επιβεβαίωση κωδικού') }}</label>
                                <input type="password" id="password_confirmation" name="password_confirmation" required
                                    class="w-full px-4 py-2.5 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors"
                                    placeholder="••••••••">
                            </div>
                        </div>

                        {{-- Plan selection: trial (default) or a paid plan --}}
                        @php
                            $plans = \App\Models\Plan::active()->ordered()->get();
                            $trialEnabled = (bool) config('subscription.trial.enabled');
                            $trialDays = (int) config('subscription.trial.days');
                            $trialLimit = (int) config('subscription.trial.invoice_limit');
                            // Only an explicit plan choice (old input or ?plan=) preselects a paid plan; UTM or other query params never do.
                            $requested = old('plan_id', request()->query('plan'));
                            $requested = is_scalar($requested) ? (string) $requested : null;
                            $requestedPlan = $requested === null ? null
                                : $plans->first(fn ($p) => $requested === (string) $p->id || $requested === $p->slug);
                            $selectedChoice = $requestedPlan ? (string) $requestedPlan->id
                                : ($trialEnabled ? 'trial' : (string) optional($plans->first(fn ($p) => $p->isProfessional()) ?? $plans->first())->id);
                            $trialButton = __('Έναρξη δωρεάν δοκιμής');
                            $paidButton = __('Συνέχεια στην πληρωμή');
                        @endphp

                        <div x-data="{ choice: @js($selectedChoice) }" class="space-y-4">
                        @if($trialEnabled)
                            <div class="mt-2">
                                <label class="relative cursor-pointer group block">
                                    <input type="radio" name="plan_id" value="trial" x-model="choice"
                                        {{ $selectedChoice === 'trial' ? 'checked' : '' }}
                                        class="peer sr-only">
                                    <div class="p-4 rounded-xl border-2 border-gray-200 peer-checked:border-obs-signal peer-checked:bg-obs-signal-soft hover:border-gray-300 transition-all" data-trial-card>
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="font-semibold text-gray-900">{{ __('Δωρεάν δοκιμή :days ημερών', ['days' => $trialDays]) }}</span>
                                            <span class="text-xl font-bold text-gray-900">{{ money_el(0, 'EUR', 0) }}</span>
                                        </div>
                                        <div class="text-sm text-gray-700 mt-1">{{ __('Έως :count τιμολόγια συνολικά', ['count' => number_el($trialLimit)]) }}</div>
                                        <div class="text-sm text-obs-signal mt-1">{{ __('Χωρίς κάρτα · χωρίς αυτόματη ανανέωση ή χρέωση') }}</div>
                                    </div>
                                </label>
                                <p class="mt-2 text-xs text-gray-500">{{ __('Για νέους λογαριασμούς. Ο λογαριασμός δημιουργείται αμέσως. Η δοκιμή λήγει μετά από :days ημέρες ή :count τιμολόγια, ό,τι έρθει πρώτο· μετά η μεταφόρτωση σταματά μέχρι να επιλέξετε πακέτο. Δεν γίνεται καμία χρέωση χωρίς δική σας ενέργεια.', ['days' => $trialDays, 'count' => number_el($trialLimit)]) }}</p>
                            </div>
                        @endif

                        @if($plans->isNotEmpty())
                            <div class="mt-2">
                                <label class="block text-sm font-medium text-gray-700 mb-3">{{ $trialEnabled ? __('ή επιλέξτε πακέτο συνδρομής') : __('Επιλέξτε πακέτο') }}</label>
                                <div class="grid grid-cols-1 sm:grid-cols-{{ min($plans->count(), 3) }} gap-3">
                                    @foreach($plans as $plan)
                                        <label class="relative cursor-pointer group">
                                            <input type="radio" name="plan_id" value="{{ $plan->id }}" x-model="choice"
                                                {{ $selectedChoice === (string) $plan->id ? 'checked' : '' }}
                                                class="peer sr-only">
                                            <div class="p-4 rounded-xl border-2 border-gray-200 peer-checked:border-obs-accent peer-checked:bg-obs-accent-soft hover:border-gray-300 transition-all">
                                                <div class="flex items-center justify-between mb-2">
                                                    <span class="font-semibold text-gray-900">{{ $plan->name }}</span>
                                                    <div class="w-4 h-4 rounded-full border-2 border-gray-300 peer-checked:border-obs-accent peer-checked:bg-obs-accent flex items-center justify-center">
                                                        <svg class="w-2.5 h-2.5 text-white hidden peer-checked:block" fill="currentColor" viewBox="0 0 20 20">
                                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                                        </svg>
                                                    </div>
                                                </div>
                                                <div class="text-2xl font-bold text-gray-900">
                                                    {{ $plan->formatted_price }}
                                                    <span class="text-sm font-normal text-gray-500">{{ __('/μήνα') }}</span>
                                                </div>
                                                <div class="text-sm text-gray-500 mt-1">
                                                    {{ number_el($plan->invoice_limit) }} {{ __('τιμολόγια/μήνα') }}
                                                </div>
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                                @include('partials.vat-note', ['class' => 'mt-2 text-xs text-gray-500'])
                                @if($trialEnabled)
                                    <p class="mt-1 text-xs text-gray-500">{{ __('Τα πακέτα συνδρομής πληρώνονται με κάρτα μέσω Stripe στο επόμενο βήμα και ανανεώνονται μηνιαία μέχρι να τα ακυρώσετε.') }}</p>
                                @endif
                            </div>
                        @endif
                        @error('plan_id')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror

                        <!-- Terms (explicit, unticked, server-validated) -->
                        <div>
                            <div class="flex items-start">
                                <input type="checkbox" id="terms" name="terms" value="1" required {{ old('terms') ? 'checked' : '' }}
                                    class="w-4 h-4 mt-0.5 text-obs-accent border-obs-line-2 rounded focus:ring-obs-accent">
                                <label for="terms" class="ml-2 text-sm text-gray-600">
                                    {{ __('Αποδέχομαι τους') }} <a href="{{ lroute('legal.terms') }}" target="_blank" rel="noopener" class="text-obs-accent-700 hover:text-obs-accent underline">{{ __('Όρους Χρήσης') }}</a>
                                    {{ __('και έχω διαβάσει την') }} <a href="{{ lroute('legal.privacy') }}" target="_blank" rel="noopener" class="text-obs-accent-700 hover:text-obs-accent underline">{{ __('Πολιτική Απορρήτου') }}</a>.
                                </label>
                            </div>
                            @error('terms')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <p class="text-xs text-gray-500">{{ __('Τα αποτελέσματα της εξαγωγής παράγονται αυτόματα και πρέπει να ελέγχονται από εσάς ή τον λογιστή σας πριν από κάθε λογιστική ή φορολογική χρήση.') }}</p>

                        <!-- Submit -->
                        <button type="submit" 
                            class="w-full py-3 px-4 obs-btn-ai text-white font-bold rounded-full hover:shadow-xl transform hover:-translate-y-0.5 motion-reduce:transform-none transition-all duration-200">
                            <span x-text="choice === 'trial' ? @js($trialButton) : @js($paidButton)">{{ $selectedChoice === 'trial' ? $trialButton : $paidButton }}</span>
                        </button>
                        </div>
                    </form>

                    <!-- Login link -->
                    <p class="mt-6 text-center text-sm text-gray-600">
                        {{ __('Έχετε ήδη λογαριασμό;') }}
                        <a href="{{ route('login') }}" class="text-obs-accent-700 hover:text-obs-accent font-semibold">
                            {{ __('Σύνδεση') }}
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    @include('partials.legal-links', ['variant' => 'auth'])
</body>
</html>
