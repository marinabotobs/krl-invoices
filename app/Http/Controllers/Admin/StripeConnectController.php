<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\StripeSettings;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StripeConnectController extends Controller
{
    /**
     * Display the Stripe setup page.
     */
    public function setup()
    {
        $settings = StripeSettings::query()->first();

        $state = [
            'hasPublic' => filled($settings?->stripe_publishable_key),
            'hasSecret' => filled($settings?->stripe_secret_key),
            'hasWebhook' => filled($settings?->stripe_webhook_secret),
            'verified' => $settings?->isConfigured() ?? false,
            'mode' => $settings?->livemode,
            'account' => $settings?->account_details['business_name'] ?? null,
            'accountId' => $settings?->account_details['account_id'] ?? null,
        ];

        return response()->view('admin.stripe.setup', compact('state'))->header('Cache-Control', 'private, no-store');
    }

    /**
     * Redirect to Stripe Connect OAuth.
     */
    public function connect(Request $request)
    {
        $clientId = config('services.stripe.client_id');
        
        if (!$clientId) {
            return redirect()->route('admin.stripe.setup')
                ->with('error', 'Το Stripe Client ID δεν έχει ρυθμιστεί. Προσθέστε το STRIPE_CLIENT_ID στο αρχείο .env.');
        }

        $state = Str::random(48);
        $request->session()->put('stripe_connect_state', $state);
        $params = http_build_query([
            'state' => $state,
            'response_type' => 'code',
            'client_id' => $clientId,
            'scope' => 'read_write',
            'redirect_uri' => route('admin.stripe.callback'),
        ]);

        return redirect("https://connect.stripe.com/oauth/authorize?{$params}");
    }

    /**
     * Handle OAuth callback from Stripe.
     */
    public function callback(Request $request)
    {
        $expectedState = $request->session()->pull('stripe_connect_state');
        $state = $request->query('state');
        if (! is_string($expectedState) || ! is_string($state) || ! hash_equals($expectedState, $state)) {
            return redirect()->route('admin.stripe.setup')->with('error', 'Η εξουσιοδότηση Stripe δεν είναι έγκυρη. Ξεκινήστε ξανά.');
        }

        if ($request->has('error')) {
            return redirect()->route('admin.stripe.setup')
                ->with('error', 'Η εξουσιοδότηση ακυρώθηκε ή απέτυχε.');
        }

        $code = $request->code;
        if (!$code) {
            return redirect()->route('admin.stripe.setup')
                ->with('error', 'Δεν ελήφθη κωδικός εξουσιοδότησης από το Stripe.');
        }

        // Exchange code for access token
        $response = Http::asForm()->post('https://connect.stripe.com/oauth/token', [
            'client_secret' => config('services.stripe.secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
        ]);

        if (!$response->successful()) {
            $error = 'Η σύνδεση με το Stripe απέτυχε.';
            return redirect()->route('admin.stripe.setup')
                ->with('error', $error);
        }

        $data = $response->json();

        // Save credentials
        $settings = StripeSettings::getInstance();
        $settings->update([
            'stripe_publishable_key' => $data['stripe_publishable_key'] ?? null,
            'stripe_access_token' => $data['access_token'] ?? null,
            'stripe_refresh_token' => $data['refresh_token'] ?? null,
            'stripe_user_id' => $data['stripe_user_id'] ?? null,
            'livemode' => isset($data['livemode']) ? ($data['livemode'] ? 'live' : 'test') : null,
            'is_connected' => true,
        ]);

        // If we got an access token, use it as the secret key
        if (!empty($data['access_token'])) {
            $settings->update([
                'stripe_secret_key' => $data['access_token'],
            ]);
        }

        // Test connection and get account details
        $stripeService = new StripeService();
        $testResult = $stripeService->testConnection();

        if ($testResult['success']) {
            $settings->update([
                'account_details' => [
                    'account_id' => $testResult['account_id'] ?? $data['stripe_user_id'],
                    'business_name' => $testResult['business_name'] ?? null,
                ],
            ]);
        }

        return redirect()->route('admin.stripe.setup')
            ->with('success', 'Η σύνδεση με το Stripe μέσω OAuth ολοκληρώθηκε επιτυχώς.');
    }

    /**
     * Save Stripe credentials.
     */
    public function saveCredentials(Request $request)
    {
        $settings = StripeSettings::getInstance();
        $validated = $request->validate([
            'stripe_publishable_key' => ['nullable', 'string', 'max:255', 'regex:/\Apk_(test|live)_[A-Za-z0-9_]+\z/'],
            'stripe_secret_key' => ['nullable', 'string', 'max:255', 'regex:/\A(?:sk|rk)_(test|live)_[A-Za-z0-9_]+\z/'],
            'stripe_webhook_action' => ['nullable', 'in:keep,replace'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255', 'regex:/\Awhsec_[A-Za-z0-9_]+\z/'],
        ]);
        $public = $validated['stripe_publishable_key'] ?? $settings->stripe_publishable_key;
        $secret = $validated['stripe_secret_key'] ?? $settings->stripe_secret_key;
        $webhook = $validated['stripe_webhook_secret'] ?? null;
        $existingWebhook = $settings->stripe_webhook_secret;
        $webhookAction = $validated['stripe_webhook_action'] ?? null;
        if (! $public || ! $secret) {
            throw ValidationException::withMessages(['stripe_secret_key' => 'Στην πρώτη ρύθμιση χρειάζονται το δημοσιεύσιμο και το μυστικό κλειδί.']);
        }

        $mode = explode('_', $public)[1] ?? '';
        if (! in_array($mode, ['test', 'live'], true) || $mode !== (explode('_', $secret)[1] ?? '')) {
            throw ValidationException::withMessages(['stripe_secret_key' => 'Τα δύο κλειδιά πρέπει να είναι του ίδιου περιβάλλοντος (test ή live).']);
        }

        $keysChanged = $public !== $settings->stripe_publishable_key || $secret !== $settings->stripe_secret_key;
        if ($webhookAction === 'replace' && $webhook === null) {
            throw ValidationException::withMessages(['stripe_webhook_secret' => 'Εισαγάγετε το νέο μυστικό υπογραφής webhook.']);
        }
        if ($webhookAction === 'keep' && $webhook !== null) {
            throw ValidationException::withMessages(['stripe_webhook_action' => 'Επιλέξτε αντικατάσταση για να αποθηκεύσετε νέο μυστικό webhook.']);
        }

        if ($keysChanged && $existingWebhook !== null) {
            if ($webhookAction === null) {
                throw ValidationException::withMessages(['stripe_webhook_action' => 'Επιλέξτε ρητά αν θα διατηρήσετε ή θα αντικαταστήσετε το μυστικό webhook.']);
            }
            $previousMode = explode('_', (string) $settings->stripe_publishable_key)[1] ?? '';
            if ($mode !== $previousMode && ($webhookAction === 'keep' || $webhook === $existingWebhook)) {
                throw ValidationException::withMessages(['stripe_webhook_action' => 'Για αλλαγή μεταξύ test και live απαιτείται διαφορετικό μυστικό webhook.']);
            }
            if ($webhookAction === 'keep') {
                $webhook = $existingWebhook;
            }
        }

        if ($keysChanged) {
            $settings->update([
                'stripe_publishable_key' => $public,
                'stripe_secret_key' => $secret,
                'stripe_webhook_secret' => $webhook,
                'stripe_account_id' => null,
                'stripe_access_token' => null,
                'stripe_refresh_token' => null,
                'stripe_user_id' => null,
                'livemode' => $mode,
                'is_connected' => false,
                'account_details' => null,
            ]);
        } elseif ($webhook !== null) {
            $settings->update(['stripe_webhook_secret' => $webhook]);
        }

        return back()->with('success', $keysChanged
            ? 'Τα κλειδιά αποθηκεύτηκαν. Εκκρεμεί έλεγχος σύνδεσης.'
            : 'Οι ρυθμίσεις αποθηκεύτηκαν.');
    }

    /** Test credentials with a read-only account request. */
    public function testConnection()
    {
        $settings = StripeSettings::getInstance();
        $expectedKey = $settings->getRawOriginal('stripe_secret_key');
        $expectedPublic = $settings->stripe_publishable_key;
        if (! $expectedKey || ! $expectedPublic) {
            return back()->with('error', 'Αποθηκεύστε πρώτα τα δύο κλειδιά Stripe.');
        }
        try {
            $result = app(StripeService::class)->testConnection();
        } catch (\Throwable) {
            $result = ['success' => false];
        }
        if (! $result['success']) {
            return back()->with('error', 'Ο έλεγχος Stripe απέτυχε. Ελέγξτε τα κλειδιά και τα δικαιώματα πρόσβασης στον λογαριασμό.');
        }

        $matching = StripeSettings::query()->whereKey($settings->id)
            ->where('stripe_secret_key', $expectedKey)->where('stripe_publishable_key', $expectedPublic);
        $updated = (clone $matching)->update([
                'is_connected' => true,
                'account_details' => json_encode([
                    'account_id' => $result['account_id'] ?? null,
                    'business_name' => $result['business_name'] ?? null,
                ], JSON_THROW_ON_ERROR),
            ]);

        $verified = $updated || $matching->where('is_connected', true)->exists();

        return back()->with($verified ? 'success' : 'error', $verified
            ? 'Ο έλεγχος σύνδεσης Stripe ολοκληρώθηκε. Δεν δημιουργήθηκε πληρωμή.'
            : 'Τα κλειδιά άλλαξαν κατά τον έλεγχο. Δοκιμάστε ξανά.');
    }

    /**
     * Disconnect Stripe.
     */
    public function disconnect(Request $request)
    {
        $request->validate(['confirm_disconnect' => 'accepted']);
        $settings = StripeSettings::getInstance();
        $settings->update([
            'stripe_publishable_key' => null,
            'stripe_secret_key' => null,
            'stripe_webhook_secret' => null,
            'stripe_access_token' => null,
            'stripe_refresh_token' => null,
            'stripe_user_id' => null,
            'livemode' => null,
            'is_connected' => false,
            'account_details' => null,
        ]);

        return back()->with('success', 'Η σύνδεση με το Stripe αποσυνδέθηκε επιτυχώς.');
    }

    /**
     * Display plans management page.
     */
    public function plans()
    {
        $plans = Plan::ordered()->get();
        return view('admin.stripe.plans', compact('plans'));
    }

    /**
     * Update plan Stripe price IDs.
     */
    public function updatePlans(Request $request)
    {
        $validated = $request->validate([
            'plans' => 'required|array',
            'plans.*.id' => 'required|exists:plans,id',
            'plans.*.stripe_price_id' => 'nullable|string|starts_with:price_',
            'plans.*.price' => 'required|numeric|min:0',
            'plans.*.invoice_limit' => 'required|integer|min:1',
            'plans.*.accounting_client_limit' => 'sometimes|nullable|integer|min:0|max:100000',
            'plans.*.is_active' => 'boolean',
        ]);

        foreach ($validated['plans'] as $planData) {
            Plan::where('id', $planData['id'])->update([
                'stripe_price_id' => $planData['stripe_price_id'] ?? null,
                'price' => $planData['price'],
                'invoice_limit' => $planData['invoice_limit'],
                'is_active' => $planData['is_active'] ?? false,
                ...(array_key_exists('accounting_client_limit', $planData) ? ['accounting_client_limit' => $planData['accounting_client_limit']] : []),
            ]);
        }

        return back()->with('success', 'Τα πακέτα ενημερώθηκαν επιτυχώς.');
    }

    /**
     * Sync plans with Stripe (create products/prices).
     */
    public function syncPlans()
    {
        $stripeService = new StripeService();

        if (!$stripeService->isConfigured()) {
            return back()->with('error', 'Το Stripe δεν έχει ρυθμιστεί. Προσθέστε πρώτα τα διαπιστευτήριά σας.');
        }

        $plans = Plan::whereNull('stripe_price_id')->orWhere('stripe_price_id', '')->get();
        $synced = 0;

        foreach ($plans as $plan) {
            try {
                $priceId = $stripeService->createProductAndPrice($plan);
                $plan->update(['stripe_price_id' => $priceId]);
                $synced++;
            } catch (\Exception $e) {
                return back()->with('error', "Ο συγχρονισμός του πακέτου «{$plan->name}» απέτυχε: " . $e->getMessage());
            }
        }

        if ($synced === 0) {
            return back()->with('info', 'Όλα τα πακέτα είναι ήδη συγχρονισμένα με το Stripe.');
        }

        return back()->with('success', "Συγχρονίστηκαν επιτυχώς με το Stripe {$synced} πακέτα.");
    }
}
