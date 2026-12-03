<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([\App\Http\Middleware\TrustPreviewProxy::class, \App\Http\Middleware\PreventNonPublicIndexing::class]);
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\SetCompanyContext::class,
        ]);

        $middleware->api(append: [
            \App\Http\Middleware\SetCompanyContext::class,
        ]);

        $middleware->alias([
            'super_admin' => \App\Http\Middleware\SuperAdmin::class,
            'subscription' => \App\Http\Middleware\EnsureActiveSubscription::class,
            'invoice_limit' => \App\Http\Middleware\CheckInvoiceLimit::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash([
            'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
            'mydata_username', 'mydata_subscription_key',
        ]);
    })->create();
