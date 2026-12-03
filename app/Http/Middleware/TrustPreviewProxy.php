<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

class TrustPreviewProxy extends TrustProxies
{
    protected $proxies = ['127.0.0.1', '::1'];

    protected $headers = Request::HEADER_X_FORWARDED_PROTO;

    public function handle(Request $request, Closure $next)
    {
        if (! app()->environment('local') || ! config('app.local_https_proxy')) {
            return $next($request);
        }

        return parent::handle($request, function (Request $request) use ($next) {
            if ($request->isSecure()) {
                config(['session.secure' => true]);
            }

            return $next($request);
        });
    }
}
