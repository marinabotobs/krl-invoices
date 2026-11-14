<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OBS design system on the public pages (shared header/footer, lockup, local assets)
 * and the ERP connector add-on wording: a paid add-on set up by OBS on request,
 * never part of a subscription plan (EL + EN).
 */
class ObsDesignTest extends TestCase
{
    use RefreshDatabase;

    private const ADDON_EL = 'Έτοιμοι connectors για Soft1, Pylon, Galaxy, Prosvasis Go και Epsilon Smart διατίθενται ως add-on — μιλήστε μαζί μας';

    private const ADDON_EN = 'Ready-made connectors for Soft1, Pylon, Galaxy, Prosvasis Go and Epsilon Smart are available as an add-on — talk to us';

    public function test_greek_home_offers_erp_connectors_as_a_paid_add_on_with_cta(): void
    {
        $this->plans();

        $html = $this->get('/')->assertOk()
            ->assertSee(self::ADDON_EL)
            ->assertSee('με χωριστή χρέωση')
            ->assertSee('Δεν περιλαμβάνονται στα πακέτα συνδρομής.')
            ->assertSee('<a href="'.route('legal.contact').'" class="btn btn-light" data-connector-cta>Μιλήστε μαζί μας', false)
            ->assertDontSee('δεν περιλαμβάνονται έτοιμοι connectors')
            ->assertDontSee('Δεν υπάρχουν έτοιμοι connectors')
            ->getContent();

        $this->assertPlansMentionNoConnector($html);
    }

    public function test_english_home_offers_erp_connectors_as_a_paid_add_on_with_cta(): void
    {
        $this->plans();

        $html = $this->get('/en')->assertOk()
            ->assertSee(self::ADDON_EN)
            ->assertSee('charged separately')
            ->assertSee('They are not included in the subscription plans.')
            ->assertSee('<a href="'.route('legal.contact.en').'" class="btn btn-light" data-connector-cta>Talk to us', false)
            ->assertDontSee('no ready-made connectors are included')
            ->assertDontSee('There are no ready-made connectors')
            ->getContent();

        $this->assertPlansMentionNoConnector($html);
    }

    public function test_home_keeps_existing_claims_in_both_languages(): void
    {
        $this->plans();

        $this->get('/')->assertOk()
            ->assertSee('Η τιμή περιλαμβάνει ΦΠΑ')
            ->assertSee('Δωρεάν δοκιμή 14 ημερών για νέους λογαριασμούς')
            ->assertSee('Η υπηρεσία δεν εκδίδει παραστατικά και δεν διαβιβάζει στο myDATA.')
            ->assertSee('29,00 €')->assertSee('79,00 €')->assertSee('199,00 €');

        $this->get('/en')->assertOk()
            ->assertSee('Price includes VAT')
            ->assertSee('Free 14-day trial for new accounts')
            ->assertSee('The service does not issue invoices and does not submit anything to myDATA.');
    }

    public function test_public_pages_share_the_obs_layout_lockup_and_company_footer(): void
    {
        foreach (['/', '/en', '/terms', '/privacy', '/cookies', '/contact', '/en/terms', '/en/privacy', '/en/cookies', '/en/contact'] as $url) {
            $response = $this->get($url)->assertOk()
                ->assertSee('css/obs-base.css', false)
                ->assertSee('css/obs-site.css', false)
                ->assertSee('<span class="iai-lockup">', false)
                ->assertSee('<a href="https://obstechnologies.gr" class="iai-lockup__obs" rel="noopener" target="_blank">', false)
                ->assertSee('images/obs/obs-logo.png', false)
                ->assertSee('<footer class="site-footer">', false)
                ->assertSee('OBS TECHNOLOGIES Ε.Ε.')
                ->assertSee('Συρράκου 5, 104 44 Αθήνα')
                ->assertSee('163724403000')
                ->assertSee('+30 211 800 5101')
                ->assertSee('support@obstechnologies.com');

            // Assets are local: no hotlinked fonts/CSS from third parties or the OBS site.
            foreach (['fonts.googleapis.com', 'fonts.bunny.net', 'newsite.obstechnologies.gr', 'css/landing.css', 'adminlte.min.css'] as $external) {
                $response->assertDontSee($external, false);
            }
        }
    }

    public function test_obs_assets_exist_locally(): void
    {
        foreach (['css/obs-base.css', 'css/obs-site.css', 'css/obs-app.css', 'images/obs/obs-logo.png', 'images/invoiceai-mark.svg', 'images/favicon.svg'] as $file) {
            $this->assertFileExists(public_path($file));
        }

        preg_match_all('#url\("\.\./(fonts/obs/[^"]+\.woff2)"\)#', file_get_contents(public_path('css/obs-base.css')), $fonts);
        $this->assertNotEmpty($fonts[1]);
        foreach ($fonts[1] as $font) {
            $this->assertFileExists(public_path($font));
        }
    }

    public function test_auth_and_app_pages_carry_the_obs_brand(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('css/obs-base.css', false)
            ->assertSee('iai-lockup iai-lockup--light', false);

        $this->get('/register')->assertOk()->assertSee('css/obs-base.css', false);

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')->assertOk()
            ->assertSee('css/obs-app.css', false)
            ->assertSee('images/invoiceai-mark.svg', false);
    }

    private function assertPlansMentionNoConnector(string $html): void
    {
        $this->assertSame(1, preg_match('#<ul class="iai-plans">(.*?)</ul>\s*<div class="iai-pricing-notes">#s', $html, $m), 'pricing cards not found');
        $this->assertSame(3, substr_count($m[1], 'data-plan='));

        foreach (['connector', 'add-on', 'Soft1', 'Pylon', 'Galaxy', 'Prosvasis', 'Epsilon'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $m[1]);
        }
    }

    private function plans(): void
    {
        foreach ([['Starter', 'starter', 29, 50, 1], ['Professional', 'professional', 79, 200, 2], ['Enterprise', 'enterprise', 199, 1000, 3]] as [$name, $slug, $price, $limit, $order]) {
            Plan::create([
                'name' => $name, 'slug' => $slug, 'price' => $price, 'invoice_limit' => $limit,
                'is_active' => true, 'sort_order' => $order,
            ]);
        }
    }
}
