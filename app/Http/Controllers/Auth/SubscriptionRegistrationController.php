<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PaidRegistrationCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TrialEntitlement;
use App\Models\User;
use App\Services\StripeService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;

class SubscriptionRegistrationController extends Controller
{
    /** Registration form value for the local free trial (no Stripe). */
    public const TRIAL_CHOICE = 'trial';

    protected StripeService $stripeService;

    public function __construct(StripeService $stripeService)
    {
        $this->stripeService = $stripeService;
    }

    /**
     * Display the registration form (Step 1).
     */
    public function create(Request $request)
    {
        $plans = Plan::active()->ordered()->get();
        $selectedPlan = $request->query('plan');

        return view('auth.register', compact('plans', 'selectedPlan'));
    }

    /**
     * Handle registration form submission (Step 1).
     */
    public function store(Request $request)
    {
        $existing = $request->session()->get('registration');
        if (
            ! empty($existing['stripe_customer_id'])
            || (! empty($existing['attempt_id']) && PaidRegistrationCheckout::whereKey($existing['attempt_id'])
                ->whereNull('expired_at')->exists())
        ) {
            return redirect()->route('register.checkout')
                ->with('info', __('Υπάρχει ήδη πληρωμή σε εξέλιξη για αυτή την εγγραφή.'));
        }

        // "trial" is the only non-numeric choice; anything else must be an active paid plan.
        // Trial length/limit are never read from the request (see TrialEntitlement::startFor).
        $isTrial = $request->input('plan_id') === self::TRIAL_CHOICE;

        if (is_string($request->input('vat_number'))) {
            $request->merge(['vat_number' => \App\Rules\Afm::normalize($request->input('vat_number')) ?: null]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'company_name' => ['required', 'string', 'max:255'],
            'vat_number' => ['required', 'string', 'max:9', new \App\Rules\Afm],
            'company_address' => ['required', 'string', 'max:255'],
            'activity' => ['required', 'string', 'max:255'],
            'workspace_type' => ['sometimes', 'required', 'string', Rule::in(['business', 'accounting'])],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'plan_id' => $isTrial
                ? ['required', Rule::in(config('subscription.trial.enabled') ? [self::TRIAL_CHOICE] : [])]
                : ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'terms' => ['accepted'],
        ], [
            'company_address.required' => __('Συμπληρώστε τη διεύθυνση της επιχείρησης.'),
            'activity.required' => __('Συμπληρώστε την κύρια δραστηριότητα.'),
            'vat_number.required' => __('Συμπληρώστε το ΑΦΜ της επιχείρησης.'),
            'workspace_type.in' => __('Επιλέξτε Επιχείρηση ή Λογιστικό γραφείο.'),
            'terms.accepted' => __('Για να συνεχίσετε πρέπει να αποδεχτείτε τους Όρους Χρήσης.'),
            'plan_id.in' => __('Η δωρεάν δοκιμή δεν είναι διαθέσιμη αυτή τη στιγμή. Επιλέξτε πακέτο.'),
        ]);

        $workspaceType = $validated['workspace_type'] ?? 'business';

        if ($isTrial && PaidRegistrationCheckout::where('email_fingerprint', $this->registrationFingerprint($validated['email']))->exists()) {
            return back()->with('error', __('Υπάρχει ήδη πληρωμή σε εξέλιξη για αυτή την εγγραφή.'));
        }
        if ($isTrial) {
            return $this->startTrial($request, $workspaceType, $validated);
        }

        // Store registration data in session
        session([
            'registration' => [
                'attempt_id' => (string) Str::uuid(),
                'name' => $request->name,
                'email' => $request->email,
                'company_name' => $request->company_name,
                'workspace_type' => $workspaceType,
                'vat_number' => $validated['vat_number'] ?? null,
                'address' => $validated['company_address'] ?? null,
                'activity' => $validated['activity'] ?? null,
                // Never keep the plaintext password in the session store.
                'password_hash' => Hash::make($request->password),
                'plan_id' => $request->plan_id,
                'terms_accepted_at' => now()->toIso8601String(),
                'terms_version' => config('legal.terms_version'),
            ],
        ]);

        return redirect()->route('register.checkout');
    }

    /**
     * Free trial: create company + owner + trial entitlement in one transaction and log in.
     * No Stripe call, no customer/payment object, no card.
     */
    protected function startTrial(Request $request, string $workspaceType, array $validated)
    {
        // A half-finished paid registration must not linger next to the trial account.
        session()->forget('registration');

        $user = DB::transaction(function () use ($request, $workspaceType, $validated) {
            $company = Company::create([
                'name' => $request->company_name,
                'email' => $request->email,
                'workspace_type' => $workspaceType,
                'vat_number' => $validated['vat_number'] ?? null,
                'address' => $validated['company_address'] ?? null,
                'activity' => $validated['activity'] ?? null,
                'is_active' => true,
            ]);

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'company_id' => $company->id,
                'role' => 'owner',
            ]);

            $user->forceFill([
                'terms_accepted_at' => now(),
                'terms_version' => config('legal.terms_version'),
            ])->save();

            TrialEntitlement::startFor($company);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        $trial = $user->company->trialEntitlement;

        // The logged-in app is Greek-only.
        return redirect()->route('dashboard')->with('success',
            'Καλώς ήρθατε στο InvoiceAI! Η δωρεάν δοκιμή σας ξεκίνησε: έως '.number_el($trial->invoice_limit)
            .' τιμολόγια συνολικά μέχρι τις '.date_el($trial->ends_at, true)
            .'. Χωρίς κάρτα, χωρίς αυτόματη ανανέωση ή χρέωση.');
    }

    /**
     * Display checkout page (Step 2).
     */
    public function checkout()
    {
        $registration = session('registration');

        if (!$registration) {
            return redirect()->route('register')
                ->with('error', __('Συμπληρώστε πρώτα τη φόρμα εγγραφής.'));
        }

        $plan = Plan::findOrFail($registration['plan_id']);

        return view('auth.register-checkout', compact('registration', 'plan'));
    }

    /**
     * Open or safely resume the exact Checkout for the current browser's registration.
     */
    public function processCheckout(Request $request)
    {
        $registration = $request->session()->get('registration');

        if (! $registration) {
            return redirect()->route('register')->with('error', __('Συμπληρώστε πρώτα τη φόρμα εγγραφής.'));
        }
        // Checkouts issued before this binding was added cannot be fulfilled from a guessed callback.
        if (empty($registration['attempt_id']) && ! empty($registration['stripe_customer_id'])) {
            return $this->paidSupport();
        }
        if (! $this->stripeService->isConfigured()) {
            return back()->with('error', __('Το σύστημα πληρωμών δεν είναι διαθέσιμο αυτή τη στιγμή. Επικοινωνήστε με την υποστήριξη.'));
        }

        $attemptId = $registration['attempt_id'] ?? (string) Str::uuid();
        $request->session()->put('registration.attempt_id', $attemptId);
        $emailFingerprint = $this->registrationFingerprint($registration['email']);

        try {
            $client = $this->stripeService->getClient();
            $initialPrice = null;
            $attempt = PaidRegistrationCheckout::find($attemptId);
            if ($attempt === null) {
                if (User::where('email', $registration['email'])->exists()) {
                    return $this->paidSupport();
                }
                $other = PaidRegistrationCheckout::where('email_fingerprint', $emailFingerprint)->first();
                if ($other !== null && $other->id !== $attemptId) {
                    // A second browser cannot resume a Checkout or use the resulting login.
                    // It may only release an old lock after Stripe confirms expiry without payment.
                    if (! $other->stripe_checkout_id || $other->created_at->gt(now()->subDay())) {
                        return $this->paidSupport();
                    }
                    $oldSession = $client->checkout->sessions->retrieve($other->stripe_checkout_id);
                    if (! $this->releaseExpiredAttempt($oldSession, $other)) {
                        return $this->paidSupport();
                    }
                }
                $plan = Plan::active()->findOrFail($registration['plan_id']);
                if (! is_string($plan->stripe_price_id) || ! str_starts_with($plan->stripe_price_id, 'price_')
                    || config('subscription.currency') !== 'eur' || round((float) $plan->price * 100) < 1) {
                    return $this->paidSupport();
                }
                $binding = [
                    'email_fingerprint' => $emailFingerprint,
                    'plan_id' => $plan->id,
                    'stripe_price_id' => $plan->stripe_price_id,
                    'unit_amount' => (int) round((float) $plan->price * 100),
                    'currency' => config('subscription.currency'),
                    'locale' => StripeService::stripeLocale(),
                    'success_url' => route('register.success').'?session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => route('register.cancel'),
                ];
                $initialPrice = $client->prices->retrieve($binding['stripe_price_id']);
                if (! $this->priceIsAllowed($initialPrice, new PaidRegistrationCheckout($binding))) {
                    return redirect()->route('register.checkout')->with('error', __('Η τιμή στο Stripe δεν συμφωνεί με το πακέτο. Δεν άνοιξε πληρωμή.'));
                }
                $attempt = PaidRegistrationCheckout::firstOrCreate(['id' => $attemptId], $binding);
            }
            if ($attempt->completed_at !== null && $attempt->stripe_checkout_id !== null) {
                return redirect()->route('register.success', ['session_id' => $attempt->stripe_checkout_id]);
            }
            if ($attempt->expired_at !== null) {
                $request->session()->forget('registration.attempt_id');

                return redirect()->route('register.checkout')->with('info', __('Η προηγούμενη πληρωμή έληξε χωρίς χρέωση. Μπορείτε να ξεκινήσετε νέα.'));
            }
            if (! hash_equals((string) $attempt->email_fingerprint, $emailFingerprint)
                || (int) $attempt->plan_id !== (int) $registration['plan_id']
                || User::where('email', $registration['email'])->exists()) {
                return $this->paidSupport();
            }

            if ($attempt->stripe_checkout_id !== null) {
                $checkout = $client->checkout->sessions->retrieve($attempt->stripe_checkout_id);
                if (! $this->matchesCheckout($checkout, $attempt)) {
                    return $this->paidSupport();
                }
                if ($this->releaseExpiredAttempt($checkout, $attempt)) {
                    $request->session()->forget('registration.attempt_id');

                    return redirect()->route('register.checkout')->with('info', __('Η προηγούμενη πληρωμή έληξε χωρίς χρέωση. Μπορείτε να ξεκινήσετε νέα.'));
                }
                if ($checkout->status === 'complete' || $checkout->payment_status === 'paid') {
                    return redirect()->route('register.success', ['session_id' => $attempt->stripe_checkout_id]);
                }

                if ($checkout->status === 'open' && $this->checkoutUrlIsAllowed($checkout->url ?? null)) {
                    $price = $client->prices->retrieve($attempt->stripe_price_id);
                    if ($this->priceIsAllowed($price, $attempt) && $price->livemode === $attempt->stripe_livemode
                        && $this->checkoutAmountsMatch($checkout, $attempt, false)) {
                        return redirect()->away($checkout->url);
                    }
                }

                return $this->paidSupport();
            }

            // Stripe may remove idempotency keys after 24 hours. An attempt with an uncertain
            // provider outcome must not create another potentially payable Checkout after that.
            if ($attempt->created_at->lte(now()->subHours(23))) {
                return $this->paidSupport();
            }

            // Validate the actual Stripe Price before either creating a customer or exposing a payable link.
            $price = $initialPrice ?? $client->prices->retrieve($attempt->stripe_price_id);
            if (! $this->priceIsAllowed($price, $attempt)) {
                return redirect()->route('register.checkout')->with('error', __('Η τιμή στο Stripe δεν συμφωνεί με το πακέτο. Δεν άνοιξε πληρωμή.'));
            }

            if ($attempt->stripe_customer_id === null) {
                $customer = $client->customers->create([
                    'email' => $registration['email'],
                    'name' => $registration['name'],
                    'metadata' => ['registration' => 'pending', 'registration_id' => $attempt->id],
                ], ['idempotency_key' => 'invoiceai-register-customer-'.$attempt->id]);
                if (! is_string($customer->id ?? null) || ! str_starts_with($customer->id, 'cus_')
                    || ($customer->livemode ?? null) !== $price->livemode) {
                    return $this->paidSupport();
                }
                $attempt->update(['stripe_customer_id' => $customer->id]);
            }

            $plan = Plan::findOrFail($attempt->plan_id);
            $plan->stripe_price_id = $attempt->stripe_price_id;
            $checkout = $this->stripeService->createCheckoutSession(
                $attempt->stripe_customer_id,
                $plan,
                $attempt->success_url,
                $attempt->cancel_url,
                ['registration_id' => $attempt->id, 'plan_id' => (string) $attempt->plan_id],
                'invoiceai-register-checkout-'.$attempt->id,
                $attempt->locale,
            );
            if (! is_string($checkout->id ?? null) || ! str_starts_with($checkout->id, 'cs_')
                || ($checkout->livemode ?? null) !== $price->livemode
                || ($checkout->customer ?? null) !== $attempt->stripe_customer_id
                || ($checkout->currency ?? null) !== $attempt->currency
                || ($checkout->mode ?? null) !== 'subscription'
                || data_get($checkout, 'metadata.registration_id') !== $attempt->id
                || (string) data_get($checkout, 'metadata.plan_id') !== (string) $attempt->plan_id
                || ! $this->checkoutUrlIsAllowed($checkout->url ?? null)
                || ! $this->checkoutAmountsMatch($checkout, $attempt, false)) {
                return $this->paidSupport();
            }

            $attempt->update(['stripe_checkout_id' => $checkout->id, 'stripe_livemode' => $checkout->livemode]);

            return redirect()->away($checkout->url);
        } catch (\Exception $e) {
            // Do not log Stripe payloads, query strings, customer addresses or provider IDs.
            Log::warning('Paid signup could not open Stripe Checkout', ['exception' => $e::class]);

            return $this->paidSupport();
        }
    }

    /**
     * Verify the same hosted Checkout, then create all local records as one transaction.
     */
    public function success(Request $request)
    {
        $registration = $request->session()->get('registration');
        $sessionId = $request->query('session_id');
        $attempt = ! empty($registration['attempt_id']) ? PaidRegistrationCheckout::find($registration['attempt_id']) : null;

        if (! $attempt || ! is_string($sessionId) || ! $attempt->stripe_checkout_id
            || ! hash_equals($attempt->stripe_checkout_id, $sessionId)
            || (int) $attempt->plan_id !== (int) $registration['plan_id']) {
            return $this->paidSupport();
        }
        if ($attempt->expired_at !== null) {
            return $this->paidSupport();
        }
        if ($attempt->completed_at !== null) {
            $user = User::find($attempt->completed_user_id);

            return $user ? $this->finishPaidSession($request, $user) : $this->paidSupport();
        }
        if (! hash_equals((string) $attempt->email_fingerprint, $this->registrationFingerprint($registration['email']))
            || empty($registration['password_hash'])) {
            return $this->paidSupport();
        }

        try {
            $checkout = $this->stripeService->getClient()->checkout->sessions->retrieve($sessionId, [
                'expand' => ['line_items', 'subscription'],
            ]);
            if (! $this->matchesCheckout($checkout, $attempt)) {
                return $this->paidSupport();
            }
            if ($checkout->status !== 'complete' || $checkout->payment_status !== 'paid') {
                return redirect()->route('register.checkout')
                    ->with('info', __('Η πληρωμή δεν έχει επιβεβαιωθεί. Δεν δημιουργήθηκε συνδρομή.'));
            }

            $lines = data_get($checkout, 'line_items.data');
            $stripeSubscription = $checkout->subscription;
            $stripeSubscriptionId = data_get($stripeSubscription, 'id');
            $items = data_get($stripeSubscription, 'items.data');
            $item = $items[0] ?? null;
            // Stripe Basil and later put billing dates on subscription items.
            $start = data_get($item, 'current_period_start') ?? data_get($stripeSubscription, 'current_period_start');
            $end = data_get($item, 'current_period_end') ?? data_get($stripeSubscription, 'current_period_end');
            if (! $this->checkoutAmountsMatch($checkout, $attempt, true)
                || ! is_array($lines) || count($lines) !== 1 || data_get($checkout, 'line_items.has_more') !== false
                || data_get($lines[0], 'price.id') !== $attempt->stripe_price_id
                || data_get($lines[0], 'price.currency') !== $attempt->currency
                || data_get($lines[0], 'price.unit_amount') !== $attempt->unit_amount
                || data_get($lines[0], 'quantity') !== 1
                || ! is_string($stripeSubscriptionId) || ! str_starts_with($stripeSubscriptionId, 'sub_')
                || data_get($stripeSubscription, 'customer') !== $attempt->stripe_customer_id
                || data_get($stripeSubscription, 'status') !== 'active'
                || ! is_array($items) || count($items) !== 1 || data_get($stripeSubscription, 'items.has_more') !== false
                || data_get($item, 'quantity') !== 1
                || data_get($item, 'price.id') !== $attempt->stripe_price_id
                || data_get($item, 'price.currency') !== $attempt->currency
                || data_get($item, 'price.unit_amount') !== $attempt->unit_amount
                || ! is_int($start) || ! is_int($end) || $start <= 0 || $end <= $start) {
                return $this->paidSupport();
            }

            [$user, $created] = DB::transaction(function () use ($attempt, $registration, $stripeSubscriptionId, $start, $end) {
                $locked = PaidRegistrationCheckout::lockForUpdate()->findOrFail($attempt->id);
                if ($locked->completed_at !== null) {
                    return [User::findOrFail($locked->completed_user_id), false];
                }
                if ($locked->expired_at !== null || $locked->stripe_checkout_id !== $attempt->stripe_checkout_id) {
                    throw new \RuntimeException('Checkout binding changed.');
                }

                $company = Company::create([
                    'name' => $registration['company_name'],
                    'email' => $registration['email'],
                    'workspace_type' => ($registration['workspace_type'] ?? null) === 'accounting' ? 'accounting' : 'business',
                    'vat_number' => $registration['vat_number'] ?? null,
                    'address' => $registration['address'] ?? null,
                    'activity' => $registration['activity'] ?? null,
                    'is_active' => true,
                ]);

                $user = User::create([
                    'name' => $registration['name'],
                    'email' => $registration['email'],
                    'password' => $registration['password_hash'],
                    'company_id' => $company->id,
                    'role' => 'owner',
                ]);
                $user->forceFill([
                    'terms_accepted_at' => \Carbon\Carbon::parse($registration['terms_accepted_at']),
                    'terms_version' => $registration['terms_version'],
                ])->save();

                Subscription::create([
                    'company_id' => $company->id,
                    'plan_id' => $attempt->plan_id,
                    'stripe_subscription_id' => $stripeSubscriptionId,
                    'stripe_customer_id' => $attempt->stripe_customer_id,
                    'status' => 'active',
                    'current_period_start' => \Carbon\Carbon::createFromTimestamp($start),
                    'current_period_end' => \Carbon\Carbon::createFromTimestamp($end),
                ]);

                $locked->update(['completed_at' => now(), 'completed_user_id' => $user->id, 'email_fingerprint' => null]);

                return [$user, true];
            }, 3);
        } catch (\Exception $e) {
            Log::warning('Paid signup could not be completed', ['exception' => $e::class]);

            return $this->paidSupport();
        }

        // These are supplemental actions. A remote or notification failure must not
        // present an already committed and paid registration as incomplete.
        if ($created) {
            try {
                $this->stripeService->getClient()->customers->update($attempt->stripe_customer_id, [
                    'metadata' => ['company_id' => (string) $user->company_id, 'registration' => 'completed'],
                ]);
            } catch (\Exception $e) {
                Log::warning('Paid signup Stripe metadata sync did not complete', ['exception' => $e::class]);
            }
            try {
                event(new Registered($user));
            } catch (\Exception $e) {
                Log::warning('Paid signup notification did not complete', ['exception' => $e::class]);
            }
        }

        return $this->finishPaidSession($request, $user);
    }

    private function registrationFingerprint(string $email): string
    {
        return hash_hmac('sha256', $email, (string) config('app.key'));
    }

    private function matchesCheckout(mixed $checkout, PaidRegistrationCheckout $attempt): bool
    {
        return ($checkout->id ?? null) === $attempt->stripe_checkout_id
            && ($checkout->customer ?? null) === $attempt->stripe_customer_id
            && ($checkout->mode ?? null) === 'subscription'
            && ($checkout->currency ?? null) === $attempt->currency
            && ($checkout->livemode ?? null) === $attempt->stripe_livemode
            && data_get($checkout, 'metadata.registration_id') === $attempt->id
            && (string) data_get($checkout, 'metadata.plan_id') === (string) $attempt->plan_id;
    }

    private function releaseExpiredAttempt(mixed $checkout, PaidRegistrationCheckout $attempt): bool
    {
        if (! $this->matchesCheckout($checkout, $attempt)
            || ($checkout->status ?? null) !== 'expired'
            || ($checkout->payment_status ?? null) !== 'unpaid') {
            return false;
        }

        return PaidRegistrationCheckout::whereKey($attempt->id)
            ->where('stripe_checkout_id', $attempt->stripe_checkout_id)
            ->whereNull('completed_at')->whereNull('expired_at')
            ->update(['expired_at' => now(), 'email_fingerprint' => null]) === 1;
    }

    private function priceIsAllowed(mixed $price, PaidRegistrationCheckout $attempt): bool
    {
        return ($price->id ?? null) === $attempt->stripe_price_id
            && ($price->active ?? null) === true
            && ($price->type ?? null) === 'recurring'
            && ($price->currency ?? null) === $attempt->currency
            && ($price->unit_amount ?? null) === $attempt->unit_amount
            && ($price->billing_scheme ?? null) === 'per_unit'
            && is_bool($price->livemode ?? null)
            && data_get($price, 'recurring.interval') === 'month'
            && data_get($price, 'recurring.interval_count') === 1
            && data_get($price, 'recurring.usage_type') === 'licensed';
    }

    private function checkoutAmountsMatch(mixed $checkout, PaidRegistrationCheckout $attempt, bool $requireKnown): bool
    {
        foreach (['amount_subtotal', 'amount_total'] as $field) {
            $amount = $checkout->{$field} ?? null;
            if (($amount !== null || $requireKnown) && $amount !== $attempt->unit_amount) {
                return false;
            }
        }

        return true;
    }

    private function checkoutUrlIsAllowed(mixed $url): bool
    {
        if (! is_string($url)) {
            return false;
        }
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && ($parts['host'] ?? null) === 'checkout.stripe.com'
            && ! isset($parts['port']) && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    private function finishPaidSession(Request $request, User $user)
    {
        Auth::login($user);
        $request->session()->forget('registration');
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', __('Καλώς ήρθατε στο InvoiceAI! Ο λογαριασμός σας δημιουργήθηκε.'));
    }

    private function paidSupport()
    {
        return redirect()->route(session('registration') ? 'register.checkout' : 'register')
            ->with('error', __('Η πληρωμή δεν μπορεί να επιβεβαιωθεί με ασφάλεια. Μην πληρώσετε δεύτερη φορά. Επικοινωνήστε με την υποστήριξη στο :email.', ['email' => config('legal.company.support_email')]));
    }

    /**
     * Handle canceled checkout.
     */
    public function cancel()
    {
        return redirect()->route('register.checkout')
            ->with('info', __('Η πληρωμή ακυρώθηκε. Μπορείτε να δοκιμάσετε ξανά όποτε θέλετε.'));
    }
}
