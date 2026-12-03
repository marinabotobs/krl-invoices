<?php

namespace App\Support;

final class PublicSeo
{
    private const PAGES = ['home', 'legal.terms', 'legal.privacy', 'legal.cookies', 'legal.contact'];

    public static function url(string $route, array $parameters = []): string
    {
        return rtrim(config('legal.service.url'), '/').route($route, $parameters, absolute: false);
    }

    public static function asset(string $path): string
    {
        return rtrim(config('legal.service.url'), '/').'/'.ltrim($path, '/');
    }

    public static function variants(?string $route = null): array
    {
        $route ??= request()->route()?->getName();
        $base = preg_replace('/\.en$/', '', $route ?? '');
        if (! in_array($base, [...self::PAGES, 'demo'], true)) {
            return [];
        }

        return ['el' => self::url($base), 'en' => self::url($base.'.en')];
    }

    public static function indexableHost(string $host): bool
    {
        return strcasecmp($host, parse_url(config('legal.service.url'), PHP_URL_HOST) ?: '') === 0;
    }

    public static function indexableRoute(?string $route): bool
    {
        return $route === 'seo.sitemap' || in_array(preg_replace('/\.en$/', '', $route ?? ''), self::PAGES, true);
    }

    public static function sitemap(): array
    {
        return array_map(self::variants(...), self::PAGES);
    }

    public static function homeGraph(string $language, iterable $plans): array
    {
        $home = self::url('home');
        $page = self::url($language === 'en' ? 'home.en' : 'home');
        $company = config('legal.company');
        $org = rtrim($company['website'], '/').'/#organization';
        $site = $home.'#website';
        $app = $home.'#application';
        $offers = [];
        foreach ($plans as $plan) {
            if (! is_numeric($plan->price) || (float) $plan->price <= 0) {
                continue;
            }
            $currency = config('subscription.currency', 'eur');
            $offers[] = [
                '@type' => 'Offer', 'name' => $plan->name,
                'url' => $page.'#pricing', 'price' => number_format((float) $plan->price, 2, '.', ''),
                'priceCurrency' => strtoupper($currency),
            ];
        }
        $appNode = [
            '@type' => 'WebApplication', '@id' => $app, 'name' => 'InvoiceAI',
            'url' => $page, 'description' => __('landing.description'),
            'applicationCategory' => 'BusinessApplication',
            'browserRequirements' => 'Requires a web browser with JavaScript enabled.',
            'publisher' => ['@id' => $org],
            'featureList' => __('landing.schema_features'),
        ];
        if ($offers !== []) {
            $appNode['offers'] = $offers;
        }

        return ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'Organization', '@id' => $org, 'name' => $company['brand'], 'legalName' => $company['name'],
                'url' => $company['website'], 'logo' => self::asset('images/obs/obs-logo.png')],
            ['@type' => 'WebSite', '@id' => $site, 'url' => $home, 'name' => 'InvoiceAI',
                'inLanguage' => ['el', 'en'], 'publisher' => ['@id' => $org]],
            ['@type' => 'WebPage', '@id' => $page.'#webpage', 'url' => $page,
                'name' => __('landing.title'), 'description' => __('landing.description'), 'inLanguage' => $language,
                'isPartOf' => ['@id' => $site], 'mainEntity' => ['@id' => $app]],
            $appNode,
        ]];
    }
}
