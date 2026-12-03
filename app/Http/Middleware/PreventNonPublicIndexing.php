<?php

namespace App\Http\Middleware;

use App\Support\PublicSeo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventNonPublicIndexing
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! PublicSeo::indexableHost($request->getHost()) || ! PublicSeo::indexableRoute($request->route()?->getName())) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
