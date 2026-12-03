<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Company;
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
            'company_address' => ['nullable', 'string', 'max:255'],
            'activity_code' => ['nullable', 'string', 'regex:/\A[0-9]{2,8}\z/'],
            'activity' => ['nullable', 'string', 'max:255'],
            'workspace_type' => ['sometimes', 'required', 'string', Rule::in(['business', 'accounting'])],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'plan_id' => $isTrial
                ? ['required', Rule::in(config('subscription.trial.enabled') ? [self::TRIAL_CHOICE] : [])]
                : ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'terms' => ['accepted'],
        ], [
            'vat_number.required' => __('Συμπληρώστε το ΑΦΜ της επιχείρησης.'),
            'workspace_type.in' => __('Επιλέξτε Επιχείρηση ή Λογιστικό γραφείο.'),
            'terms.accepted' => __('Για να συνεχίσετε πρέπει να αποδεχτείτε τους Όρους Χρήσης.'),
            'plan_id.in' => __('Η δωρεάν δοκιμή δεν είναι διαθέσιμη αυτή τη στιγμή. Επιλέξτε πακέτο.'),
        ]);

        $workspaceType = $validated['workspace_type'] ?? 'business';

        if ($isTrial) {
            return $this->startTrial($request, $workspaceType, $validated);
        }

        // Store registration data in session
        session([
            'registration' => [
                'name' => $request->name,
                'email' => $request->email,
                'company_name' => $request->company_name,
                'workspace_type' => $workspaceType,
                'vat_number' => $validated['vat_number'] ?? null,
                'address' => $validated['company_address'] ?? null,
                'activity_code' => $validated['activity_code'] ?? null,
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
                'activity_code' => $validated['activity_code'] ?? null,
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
     * Process checkout and create Stripe session.
     */
    public function processCheckout()
    {
        $registration = session('registration');

        if (!$registration) {
            return redirect()->route('register')
                ->with('error', __('Συμπληρώστε πρώτα τη φόρμα εγγραφής.'));
        }

        if (!$this->stripeService->isConfigured()) {
            return back()->with('error', __('Το σύστημα πληρωμών δεν είναι διαθέσιμο αυτή τη στιγμή. Επικοινωνήστε με την υποστήριξη.'));
        }

        $plan = Plan::findOrFail($registration['plan_id']);

        // Create a temporary customer in Stripe
        try {
            $customer = $this->stripeService->getClient()->customers->create([
                'email' => $registration['email'],
                'name' => $registration['name'],
                'metadata' => [
                    'company_name' => $registration['company_name'],
                    'registration' => 'pending',
                ],
            ]);

            // Store customer ID in session
            session(['registration.stripe_customer_id' => $customer->id]);

            // Create Checkout session
            $session = $this->stripeService->createCheckoutSession(
                $customer->id,
                $plan,
                route('register.success') . '?session_id={CHECKOUT_SESSION_ID}',
                route('register.cancel'),
                [
                    'registration_email' => $registration['email'],
                    'company_name' => $registration['company_name'],
                    'plan_id' => $plan->id,
                ]
            );

            return redirect($session->url);
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', __('Δεν ήταν δυνατή η έναρξη της πληρωμής. Δοκιμάστε ξανά ή επικοινωνήστε με την υποστήριξη.'));
        }
    }

    /**
     * Handle successful registration and payment.
     */
    public function success(Request $request)
    {
        $sessionId = $request->query('session_id');
        $registration = session('registration');

        if (!$registration || !$sessionId) {
            return redirect()->route('register')
                ->with('error', __('Η συνεδρία εγγραφής δεν είναι έγκυρη. Ξεκινήστε ξανά την εγγραφή.'));
        }

        try {
            // Retrieve the checkout session to verify payment
            $session = $this->stripeService->getClient()->checkout->sessions->retrieve($sessionId, [
                'expand' => ['subscription'],
            ]);

            if ($session->payment_status !== 'paid') {
                return redirect()->route('register.checkout')
                    ->with('error', __('Η πληρωμή δεν ολοκληρώθηκε. Δοκιμάστε ξανά.'));
            }

            // Create the company
            $company = Company::create([
                'name' => $registration['company_name'],
                'email' => $registration['email'],
                'workspace_type' => ($registration['workspace_type'] ?? null) === 'accounting' ? 'accounting' : 'business',
                'vat_number' => $registration['vat_number'] ?? null,
                'address' => $registration['address'] ?? null,
                'activity_code' => $registration['activity_code'] ?? null,
                'activity' => $registration['activity'] ?? null,
                'is_active' => true,
            ]);

            // Create the user
            $user = User::create([
                'name' => $registration['name'],
                'email' => $registration['email'],
                'password' => $registration['password_hash'] ?? Hash::make($registration['password']),
                'company_id' => $company->id,
                'role' => 'owner',
            ]);

            // Record the explicit Terms acceptance given at step 1.
            $user->forceFill([
                'terms_accepted_at' => isset($registration['terms_accepted_at'])
                    ? \Carbon\Carbon::parse($registration['terms_accepted_at'])
                    : now(),
                'terms_version' => $registration['terms_version'] ?? config('legal.terms_version'),
            ])->save();

            // Create the subscription record
            $plan = Plan::findOrFail($registration['plan_id']);
            $stripeSubscription = $session->subscription;

            Subscription::create([
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'stripe_subscription_id' => $stripeSubscription->id,
                'stripe_customer_id' => $session->customer,
                'status' => $stripeSubscription->status,
                'current_period_start' => \Carbon\Carbon::createFromTimestamp($stripeSubscription->current_period_start),
                'current_period_end' => \Carbon\Carbon::createFromTimestamp($stripeSubscription->current_period_end),
            ]);

            // Update Stripe customer metadata
            $this->stripeService->getClient()->customers->update($session->customer, [
                'metadata' => [
                    'company_id' => $company->id,
                    'company_name' => $company->name,
                    'registration' => 'completed',
                ],
            ]);

            // Clear registration session
            session()->forget('registration');

            // Fire registered event
            event(new Registered($user));

            // Log the user in
            Auth::login($user);

            return redirect()->route('dashboard')
                ->with('success', __('Καλώς ήρθατε στο InvoiceAI! Ο λογαριασμός σας δημιουργήθηκε.'));
        } catch (\Exception $e) {
            report($e);

            return redirect()->route('register')
                ->with('error', __('Δεν ήταν δυνατή η ολοκλήρωση της εγγραφής. Αν έχει γίνει χρέωση, επικοινωνήστε με την υποστήριξη στο :email.', ['email' => config('legal.company.support_email')]));
        }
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
