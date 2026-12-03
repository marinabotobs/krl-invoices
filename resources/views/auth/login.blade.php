<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Σύνδεση') }} - InvoiceAI</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/obs-base.css') }}?v={{ @filemtime(public_path('css/obs-base.css')) ?: '1' }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased">
    <div class="min-h-screen flex">
        <!-- Left side - Branding -->
        <div class="hidden md:flex md:w-1/2 lg:w-1/2 obs-auth-panel p-8 lg:p-12 flex-col justify-between relative overflow-hidden">

            <!-- Logo -->
            <div class="relative z-10">
                @include('partials.brand-lockup', ['variant' => 'light'])
            </div>
            
            <!-- Hero Illustration -->
            <div class="relative z-10 flex-1 flex items-center justify-center py-8">
                <svg class="w-full max-w-xs lg:max-w-sm" viewBox="0 0 400 300" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <!-- Document base -->
                    <rect x="100" y="40" width="200" height="240" rx="8" fill="white" fill-opacity="0.95"/>
                    <rect x="100" y="40" width="200" height="50" rx="8" fill="white"/>
                    <rect x="100" y="82" width="200" height="198" fill="white" fill-opacity="0.95"/>
                    
                    <!-- Document header -->
                    <rect x="120" y="60" width="80" height="8" rx="2" fill="#E7F1FA"/>
                    <rect x="260" y="60" width="20" height="8" rx="2" fill="#C3CFDC"/>
                    
                    <!-- Document lines -->
                    <rect x="120" y="110" width="160" height="6" rx="2" fill="#E7F1FA"/>
                    <rect x="120" y="130" width="140" height="6" rx="2" fill="#F6F8FB"/>
                    <rect x="120" y="150" width="160" height="6" rx="2" fill="#E7F1FA"/>
                    <rect x="120" y="170" width="100" height="6" rx="2" fill="#F6F8FB"/>
                    
                    <!-- Table section -->
                    <rect x="120" y="200" width="160" height="1" fill="#C3CFDC"/>
                    <rect x="120" y="210" width="60" height="6" rx="2" fill="#57ABE0"/>
                    <rect x="220" y="210" width="40" height="6" rx="2" fill="#1571B8"/>
                    <rect x="120" y="230" width="60" height="6" rx="2" fill="#57ABE0"/>
                    <rect x="220" y="230" width="40" height="6" rx="2" fill="#1571B8"/>
                    <rect x="120" y="250" width="160" height="1" fill="#C3CFDC"/>
                    
                    <!-- AI Processing indicator -->
                    <circle cx="320" cy="120" r="35" fill="white" fill-opacity="0.2"/>
                    <circle cx="320" cy="120" r="25" fill="white" fill-opacity="0.3"/>
                    <path d="M310 115L318 123L330 111" stroke="#57D0B8" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    
                    <!-- Sparkles -->
                    <circle cx="85" cy="80" r="3" fill="#57D0B8"/>
                    <circle cx="340" cy="200" r="2" fill="#57D0B8"/>
                    <circle cx="70" cy="180" r="2" fill="#57ABE0"/>
                    <circle cx="350" cy="70" r="3" fill="#0E9488"/>
                    
                    <!-- Floating elements -->
                    <rect x="50" y="120" width="30" height="30" rx="6" fill="white" fill-opacity="0.2" transform="rotate(-12 65 135)"/>
                    <rect x="330" y="220" width="25" height="25" rx="5" fill="white" fill-opacity="0.15" transform="rotate(8 342 232)"/>
                </svg>
            </div>

            <!-- Features -->
            <div class="relative z-10 space-y-3">
                <div class="flex items-center space-x-3 text-white/90">
                    <svg class="w-5 h-5 text-[#57d0b8] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span class="text-sm">{{ __('Εξαγωγή δεδομένων τιμολογίων με τεχνητή νοημοσύνη') }}</span>
                </div>
                <div class="flex items-center space-x-3 text-white/90">
                    <svg class="w-5 h-5 text-[#57d0b8] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span class="text-sm">{{ __('Δεδομένα διαχωρισμένα ανά εταιρεία') }}</span>
                </div>
            </div>
            
            <p class="relative z-10 text-[#9fb0c0] text-sm mt-6">&copy; {{ date('Y') }} InvoiceAI · {{ config('legal.company.name') }}</p>
        </div>

        <!-- Right side - Login Form -->
        <div class="w-full md:w-1/2 lg:w-1/2 flex items-center justify-center p-6 sm:p-8 lg:p-12 bg-obs-paper">
            <div class="w-full max-w-md">
                <!-- Mobile logo -->
                <div class="md:hidden text-center mb-8">
                    @include('partials.brand-lockup')
                </div>

                <div class="bg-white rounded-[22px] border border-obs-line shadow-[0_2px_6px_-2px_rgba(12,28,46,.08),0_32px_64px_-24px_rgba(12,28,46,.22)] p-6 sm:p-8">
                    <div class="text-center mb-8">
                        <h2 class="text-[28px] leading-tight font-extrabold tracking-tight text-obs-ink">{{ __('Καλώς ήρθατε') }}</h2>
                        <p class="text-gray-500 mt-2">{{ __('Συνδεθείτε στον λογαριασμό σας') }}</p>
                    </div>

                    @if (session('status'))
                        <div class="mb-4 p-4 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm">
                            {{ session('status') }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login') }}" class="space-y-5">
                        @csrf

                        <!-- Email -->
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                                class="w-full px-4 py-3 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('email') border-red-500 @enderror"
                                placeholder="you@company.gr">
                            @error('email')
                                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Password -->
                        <div>
                            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">{{ __('Κωδικός πρόσβασης') }}</label>
                            <input type="password" id="password" name="password" required
                                class="w-full px-4 py-3 rounded-xl border border-obs-line-2 focus:ring-2 focus:ring-obs-accent focus:border-obs-accent transition-colors @error('password') border-red-500 @enderror"
                                placeholder="••••••••">
                            @error('password')
                                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Remember & Forgot -->
                        <div class="flex items-center justify-between">
                            <label class="flex items-center">
                                <input type="checkbox" name="remember" class="w-4 h-4 text-obs-accent border-obs-line-2 rounded focus:ring-obs-accent">
                                <span class="ml-2 text-sm text-gray-600">{{ __('Να με θυμάσαι') }}</span>
                            </label>
                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}" class="text-sm text-obs-accent-700 hover:text-obs-accent font-medium">
                                    {{ __('Ξεχάσατε τον κωδικό;') }}
                                </a>
                            @endif
                        </div>

                        <!-- Submit -->
                        <button type="submit" 
                            class="w-full py-3 px-4 obs-btn-ai text-white font-bold rounded-full hover:shadow-xl transform hover:-translate-y-0.5 motion-reduce:transform-none transition-all duration-200">
                            {{ __('Σύνδεση') }}
                        </button>
                    </form>

                    <!-- Register link -->
                    <p class="mt-6 text-center text-sm text-gray-600">
                        {{ __('Δεν έχετε λογαριασμό;') }}
                        <a href="{{ route('register') }}" class="text-obs-accent-700 hover:text-obs-accent font-semibold">
                            {{ __('Εγγραφή') }}
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>
    @include('partials.legal-links', ['variant' => 'auth'])
</body>
</html>
