<?php

namespace App\Http\Controllers;

use App\Support\PublicSeo;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        return response()->view('seo.sitemap', ['pairs' => PublicSeo::sitemap()], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
