<?php

use App\Http\Controllers\AccountingClientController;
use App\Http\Controllers\Admin\CompanyWizardController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\StripeConnectController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\Auth\SubscriptionRegistrationController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceCsvExportController;
use App\Http\Controllers\InvoiceWorkspaceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SoftoneController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use App\Http\Controllers\WhatsAppSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', SitemapController::class)->name('seo.sitemap');

// Public pages: Greek (default) at /, English under /en.
// Each English route is the Greek route name + ".en" (see lroute() in app/helpers.php).
Route::view('/', 'welcome')->name('home')->defaults('locale', 'el');
Route::view('/en', 'welcome')->name('home.en')->defaults('locale', 'en');
Route::view('/demo', 'demo')->name('demo')->defaults('locale', 'el');
Route::view('/en/demo', 'demo')->name('demo.en')->defaults('locale', 'en');

foreach (['terms', 'privacy', 'cookies', 'contact'] as $page) {
    Route::view('/'.$page, 'legal.'.$page)->name('legal.'.$page)->defaults('locale', 'el');
    Route::view('/en/'.$page, 'legal.en.'.$page)->name('legal.'.$page.'.en')->defaults('locale', 'en');
}

Route::permanentRedirect('/oroi-xrisis', '/terms');
Route::permanentRedirect('/politiki-aporritou', '/privacy');

// Language switch for non-localized pages (auth); public pages switch via their /en twin.
Route::get('/lang/{locale}', function (string $locale) {
    abort_unless(in_array($locale, \App\Http\Middleware\SetLocale::SUPPORTED, true), 404);
    session(['locale' => $locale]);

    return redirect()->back(fallback: $locale === 'en' ? route('home.en') : route('home'));
})->name('locale.switch');

Route::get('/dashboard', InvoiceWorkspaceController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/accounting/clients', [AccountingClientController::class, 'index'])->name('accounting.clients.index');
    Route::post('/accounting/clients', [AccountingClientController::class, 'store'])->middleware('throttle:20,1')->name('accounting.clients.store');
    Route::get('/accounting/clients/{client}/mydata', [\App\Http\Controllers\ClientMydataSandboxController::class, 'show'])
        ->whereNumber('client')->name('accounting.clients.mydata');
    Route::put('/accounting/clients/{client}/mydata', [\App\Http\Controllers\ClientMydataSandboxController::class, 'update'])
        ->whereNumber('client')->middleware('throttle:8,1')->name('accounting.clients.mydata.update');
    Route::post('/accounting/clients/{client}/mydata', [\App\Http\Controllers\ClientMydataSandboxController::class, 'fetch'])
        ->whereNumber('client')->middleware('throttle:4,1')->name('accounting.clients.mydata.fetch');

    Route::post('/accounting/clients/{client}/mydata/reset-demo', \App\Http\Controllers\ResetMydataSandboxCopiesController::class)
        ->middleware('throttle:2,1')->name('accounting.clients.mydata.reset-demo');

    Route::get('/accounting/mydata/preview', \App\Http\Controllers\MydataIncomingPreviewController::class)->name('accounting.mydata.preview');

    Route::prefix('/accounting/clients/{client}/pdf-batches')->name('accounting.clients.pdf-batches.')->controller(\App\Http\Controllers\InvoicePdfBatchController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:5,1,pdf-batch-store:')->name('store');
        Route::get('/{batch}', 'show')->name('show');
        Route::get('/{batch}/status', 'status')->middleware('throttle:40,1,pdf-batch-status:')->name('status');
        Route::get('/{batch}/preview/{page}', 'previewPage')->whereNumber('page')->middleware('throttle:90,1,pdf-batch-preview-page:')->name('preview-page');
        Route::post('/{batch}/suggest', 'suggest')->middleware('throttle:2,1,pdf-batch-suggest:')->name('suggest');
        Route::post('/{batch}/confirm', 'confirm')->middleware('throttle:5,1,pdf-batch-confirm:')->name('confirm');
        Route::post('/{batch}/analyse', 'analyse')->middleware('throttle:5,1,pdf-batch-analyse:')->name('analyse');
        Route::get('/{batch}/file/{part?}', 'download')->name('download');
        Route::delete('/{batch}', 'destroy')->name('destroy');
    });

    // Invoice routes
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
    Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/export.csv', [InvoiceCsvExportController::class, '__invoke'])->middleware('throttle:10,1')->name('invoices.export');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/mydata/ai-draft', \App\Http\Controllers\MydataExpenseAiController::class)
        ->middleware('throttle:4,1')->name('invoices.mydata.ai-draft');
    Route::get('/invoices/{invoice}/file', [InvoiceController::class, 'file'])->name('invoices.file');
    Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

    Route::get('/company/softone', [SoftoneController::class, 'index'])->name('company.softone');
    Route::put('/company/softone', [SoftoneController::class, 'update'])->name('company.softone.update');
    Route::post('/company/softone/test', [SoftoneController::class, 'test'])->middleware('throttle:5,1')->name('company.softone.test');
    Route::post('/invoices/{invoice}/softone', [SoftoneController::class, 'send'])->middleware('throttle:8,1')->name('invoices.softone.send');

    // API Token routes
    Route::get('/api-tokens', [ApiTokenController::class, 'index'])->name('api.tokens.index');
    Route::post('/api-tokens', [ApiTokenController::class, 'store'])->name('api.tokens.store');
    Route::delete('/api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('api.tokens.destroy');

    // API Documentation
    Route::get('/api-documentation', function () {
        return view('api-documentation.index');
    })->name('api.documentation');

    Route::get('/api-documentation/openapi.json', function () {
        return response()->file(base_path('docs/invoiceai.openapi.json'), [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->name('api.documentation.openapi');
    Route::get('/api-documentation/markdown', function () {
        return response()->download(base_path('docs/INVOICEAI_API.md'), 'InvoiceAI-API.md', [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->name('api.documentation.markdown');

    // Company settings (for regular users)
    Route::get('/company/settings', [CompanyController::class, 'settings'])->name('company.settings');
    Route::put('/company/settings', [CompanyController::class, 'updateSettings'])->name('company.settings.update');
    // WhatsApp settings
    Route::get('/company/whatsapp', [WhatsAppSettingsController::class, 'index'])->name('company.whatsapp');
    Route::put('/company/whatsapp', [WhatsAppSettingsController::class, 'update'])->name('company.whatsapp.update');
    Route::post('/company/whatsapp/test', [WhatsAppSettingsController::class, 'testConnection'])->name('company.whatsapp.test');
    Route::post('/company/whatsapp/send-test', [WhatsAppSettingsController::class, 'sendTestMessage'])->name('company.whatsapp.send-test');

    // Billing routes
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::get('/billing/plans', [BillingController::class, 'plans'])->name('billing.plans');
    Route::post('/billing/subscribe', [BillingController::class, 'subscribe'])->name('billing.subscribe');
    Route::post('/billing/upgrade', [BillingController::class, 'upgrade'])->name('billing.upgrade');
    Route::post('/billing/downgrade', [BillingController::class, 'downgrade'])->name('billing.downgrade');
    Route::post('/billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
    Route::post('/billing/resume', [BillingController::class, 'resume'])->name('billing.resume');
    Route::get('/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
    Route::get('/billing/invoices', [BillingController::class, 'invoices'])->name('billing.invoices');
    Route::get('/billing/checkout/success', [BillingController::class, 'checkoutSuccess'])->name('billing.checkout.success');
    Route::get('/billing/checkout/cancel', [BillingController::class, 'checkoutCancel'])->name('billing.checkout.cancel');
});

// Super Admin routes
Route::middleware(['auth', 'super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    // Company management
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    // Company creation wizard
    Route::get('/companies/wizard', [CompanyWizardController::class, 'step1'])->name('companies.wizard.step1');
    Route::post('/companies/wizard/step1', [CompanyWizardController::class, 'storeStep1'])->name('companies.wizard.store-step1');
    Route::get('/companies/wizard/step2', [CompanyWizardController::class, 'step2'])->name('companies.wizard.step2');
    Route::post('/companies/wizard/step2', [CompanyWizardController::class, 'storeStep2'])->name('companies.wizard.store-step2');
    Route::get('/companies/wizard/step3', [CompanyWizardController::class, 'step3'])->name('companies.wizard.step3');
    Route::post('/companies/wizard/step3', [CompanyWizardController::class, 'storeStep3'])->name('companies.wizard.store-step3');
    Route::get('/companies/wizard/complete', [CompanyWizardController::class, 'complete'])->name('companies.wizard.complete');
    Route::get('/companies/wizard/cancel', [CompanyWizardController::class, 'cancel'])->name('companies.wizard.cancel');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
    Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
    Route::post('/companies/{company}/assign-user', [CompanyController::class, 'assignUser'])->name('companies.assign-user');

    // User management
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/impersonate', [UserController::class, 'impersonate'])->name('users.impersonate');

    Route::get('/mydata/sandbox', \App\Http\Controllers\Admin\MydataSandboxController::class)->name('mydata.sandbox');
    Route::post('/mydata/sandbox', \App\Http\Controllers\Admin\MydataSandboxController::class)
        ->middleware('throttle:4,1')->name('mydata.sandbox.fetch');

    // Stripe settings
    Route::get('/stripe/setup', [StripeConnectController::class, 'setup'])->name('stripe.setup');
    Route::get('/stripe/connect', [StripeConnectController::class, 'connect'])->name('stripe.connect');
    Route::get('/stripe/callback', [StripeConnectController::class, 'callback'])->name('stripe.callback');
    Route::post('/stripe/save-credentials', [StripeConnectController::class, 'saveCredentials'])->name('stripe.save-credentials');
    Route::post('/stripe/test', [StripeConnectController::class, 'testConnection'])->name('stripe.test');
    Route::delete('/stripe/disconnect', [StripeConnectController::class, 'disconnect'])->name('stripe.disconnect');
    Route::get('/stripe/plans', [StripeConnectController::class, 'plans'])->name('stripe.plans');
    Route::post('/stripe/plans', [StripeConnectController::class, 'updatePlans'])->name('stripe.update-plans');
    Route::post('/stripe/sync-plans', [StripeConnectController::class, 'syncPlans'])->name('stripe.sync-plans');
});

// Stop impersonating (needs to be accessible even when impersonating)
Route::middleware('auth')->post('/stop-impersonating', [UserController::class, 'stopImpersonating'])->name('stop-impersonating');

// Registration with subscription (guest routes)
Route::middleware('guest')->group(function () {
    Route::get('/register/checkout', [SubscriptionRegistrationController::class, 'checkout'])->name('register.checkout');
    Route::post('/register/checkout', [SubscriptionRegistrationController::class, 'processCheckout'])->name('register.process-checkout');
    Route::get('/register/success', [SubscriptionRegistrationController::class, 'success'])->name('register.success');
    Route::get('/register/cancel', [SubscriptionRegistrationController::class, 'cancel'])->name('register.cancel');
});

// Stripe Webhook (no auth, no CSRF)
Route::post('/webhooks/stripe', [StripeWebhookController::class, 'handle'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->name('webhooks.stripe');

require __DIR__.'/auth.php';
