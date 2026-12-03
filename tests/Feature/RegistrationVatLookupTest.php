<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Aade\RegistrationLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationVatLookupTest extends TestCase
{
    private const LOOKUP = 'https://www1.gsis.gr/wsaade/RgWsPublic2/RgWsPublic2';

    use RefreshDatabase;

    public function test_lookup_is_off_by_default_and_rejects_bad_check_digit_without_network(): void
    {
        Http::fake();
        config(['aade.registration_enabled' => false, 'aade.registration_demo' => false]);
        $this->postJson('/register/afm-lookup', ['vat_number' => '000000013'])->assertUnprocessable();
        $this->postJson('/register/afm-lookup', ['vat_number' => '000000012'])->assertOk()
            ->assertJsonPath('status', 'unavailable')->assertHeader('cache-control', 'no-store, private');
        Http::assertNothingSent();
    }

    public function test_authorized_registry_lookup_returns_only_minimal_business_fields(): void
    {
        config(['aade.registration_enabled' => true, 'aade.username' => 'fixture', 'aade.password' => 'fixture&secret']);
        Http::fake([self::LOOKUP => Http::response('<test><basic_rec><afm>000000012</afm><onomasia>Fixture Company</onomasia><postal_address>Fixture Street</postal_address><postal_address_no>1</postal_address_no><postal_zip_code>00000</postal_zip_code><postal_area_description>Fixture City</postal_area_description></basic_rec><firm_act_tab><item><firm_act_kind>2</firm_act_kind><firm_act_code>66010000</firm_act_code><firm_act_descr>Do not use secondary activity</firm_act_descr></item><item><firm_act_kind>1</firm_act_kind><firm_act_code>06201000</firm_act_code><firm_act_descr>Fixture Main Activity</firm_act_descr></item></firm_act_tab></test>')]);
        $this->get('/register')->assertOk()->assertDontSee('data-vat-action', false)->assertDontSee('data-lookup-url', false);
        $this->postJson('/register/afm-lookup', ['vat_number' => 'EL 000.000.012'])->assertOk()
            ->assertExactJson(['status' => 'unavailable']);
        Http::assertNothingSent();

        $this->actingAs(User::factory()->create());
        $this->assertSame(['status' => 'found', 'name' => 'Fixture Company', 'source' => 'aade',
            'address' => 'Fixture Street 1, 00000 Fixture City', 'activity_code' => '06201000', 'activity' => 'Fixture Main Activity'], app(RegistrationLookup::class)->find('000000012'));
        Http::assertSent(fn (Request $request) => $request->url() === self::LOOKUP
            && str_contains($request->body(), 'fixture&amp;secret')
            && str_contains($request->body(), '<typ:afm_called_for>000000012</typ:afm_called_for>'));
    }

    public function test_registration_rejects_missing_or_invalid_vat_before_creating_an_account(): void
    {
        $base = [
            'name' => 'Fixture Accountant', 'company_name' => 'Fixture Company',
            'email' => 'missing-vat@example.test', 'terms' => '1', 'plan_id' => 'trial',
            'password' => 'FixtureOnly!82', 'password_confirmation' => 'FixtureOnly!82',
        ];
        $this->from('/register')->post('/register', $base)->assertSessionHasErrors('vat_number');
        $this->from('/register')->post('/register', $base + ['vat_number' => '000000013'])
            ->assertSessionHasErrors('vat_number');
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_trial_requires_and_persists_address_and_activity_but_ignores_kad(): void
    {
        Http::fake();
        Notification::fake();
        $fields = [
            'name' => 'Fixture Accountant', 'company_name' => 'Fixture Company', 'workspace_type' => 'accounting',
            'vat_number' => 'EL 000.000.012', 'company_address' => 'Fixture Street 1',
            'activity_code' => '06201000', 'activity' => 'Fixture Main Activity',
            'email' => 'registry-fixture@example.test', 'terms' => '1', 'plan_id' => 'trial',
            'password' => 'FixtureOnly!82', 'password_confirmation' => 'FixtureOnly!82',
        ];
        $this->from('/register')->post('/register', array_diff_key($fields, array_flip(['company_address', 'activity'])))
            ->assertSessionHasErrors(['company_address', 'activity']);
        $this->assertDatabaseCount('companies', 0);
        $this->post('/register', $fields)->assertRedirect(route('dashboard'));
        $company = User::where('email', 'registry-fixture@example.test')->firstOrFail()->company;
        $this->assertSame('000000012', $company->vat_number);
        $this->assertSame('Fixture Street 1', $company->address);
        $this->assertNull($company->activity_code);
        $this->assertSame('Fixture Main Activity', $company->activity);
        Http::assertNothingSent();
    }
}
