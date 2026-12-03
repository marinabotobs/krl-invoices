<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_bilingual_org_website_and_application_graph_do_not_invent_ratings(): void
    {
        $this->seed(\Database\Seeders\PlanSeeder::class);
        foreach (['el' => 'https://invoiceai.gr/', 'en' => 'https://invoiceai.gr/en'] as $lang => $url) {
            $r = $this->get($url.'?utm_source=fixture')->assertOk()->assertHeaderMissing('X-Robots-Tag');
            $r->assertSee('<link rel="canonical" href="'.$url.'">', false)
                ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
                ->assertSee('https://invoiceai.gr/images/invoiceai-social.jpg');
            preg_match('/<script type="application\/ld\+json">(.+?)<\/script>/s', $r->getContent(), $matches);
            $graph = collect(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['@graph'])->keyBy('@type');
            $this->assertSame($url, $graph['WebPage']['url']);
            $this->assertSame($lang, $graph['WebPage']['inLanguage']);
            $this->assertSame($graph['Organization']['@id'], $graph['WebApplication']['publisher']['@id']);
            $this->assertSame($graph['WebApplication']['@id'], $graph['WebPage']['mainEntity']['@id']);
            $this->assertNotEmpty($graph['WebApplication']['offers']);
            $this->assertArrayNotHasKey('aggregateRating', $graph['WebApplication']);
            $this->assertArrayNotHasKey('review', $graph['WebApplication']);
        }
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('images/invoiceai-social.jpg')), 0, 2));
    }

    public function test_sitemap_excludes_demo_auth_preview_and_only_lists_production_urls(): void
    {
        $response = $this->get('https://invoiceai.gr/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertHeaderMissing('X-Robots-Tag');
        $xml = simplexml_load_string($response->getContent());
        $entries = array_map(fn ($entry) => (string) $entry->loc, iterator_to_array($xml->url, false));
        $this->assertCount(10, $entries);
        $this->assertContains('https://invoiceai.gr/', $entries);
        $this->assertContains('https://invoiceai.gr/en/contact', $entries);
        $this->assertNotContains('https://invoiceai.gr/demo', $entries);
        $this->assertNotContains('https://invoiceai.gr/login', $entries);
        $this->assertCount(3, $xml->url[0]->children('http://www.w3.org/1999/xhtml'));
        $this->get('https://invoiceai.gr/demo')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://invoiceai.gr/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://preview.example.test/en')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<link rel="canonical" href="https://invoiceai.gr/en">', false);
    }
}
