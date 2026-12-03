<?php

namespace Tests\Feature;

use App\Models\AccountingClientMydataConnection;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientMydataSandboxTest extends TestCase
{
    use RefreshDatabase;

    private const SANDBOX = 'https://mydataapidev.aade.gr/RequestDocs';

    private function office(string $name): Company
    {
        return Company::create(['name' => $name, 'email' => $name.'@example.test', 'workspace_type' => 'accounting']);
    }

    private function owner(Company $company, string $role = 'owner'): User
    {
        return User::factory()->create(['company_id' => $company->id, 'role' => $role]);
    }

    public function test_credentials_are_encrypted_not_displayed_or_flashed_and_blank_key_only_reuses_same_identity(): void
    {
        $office = $this->office('one');
        $client = $office->accountingClients()->create(['name' => 'Recipient A', 'vat_number' => '000000012']);
        $route = route('accounting.clients.mydata', $client);
        $this->actingAs($this->owner($office))->from($route)->put($route, [
            'mydata_username' => 'fixture-user', 'mydata_subscription_key' => 'fixture-key',
        ])->assertRedirect($route)->assertSessionHas('success');

        $raw = DB::table('accounting_client_mydata_connections')->first();
        $this->assertStringNotContainsString('fixture-user', $raw->username);
        $this->assertStringNotContainsString('fixture-key', $raw->subscription_key);
        $this->assertSame('000000012', $raw->recipient_vat);
        $this->get($route)->assertOk()->assertViewHas('configured', true)
            ->assertDontSee('fixture-user')->assertDontSee('fixture-key');
        $this->put($route, ['mydata_username' => 'different-user'])->assertRedirect($route)
            ->assertSessionHasErrors('mydata_subscription_key')->assertSessionMissing('_old_input.mydata_username');
        $this->put($route, ['mydata_username' => 'fixture-user'])->assertRedirect($route)->assertSessionHas('success');
        $this->put($route, ['mydata_username' => 'a bad user', 'mydata_subscription_key' => 'private invalid key'])
            ->assertRedirect($route)->assertSessionHasErrors(['mydata_username', 'mydata_subscription_key'])
            ->assertSessionMissing('_old_input.mydata_username')->assertSessionMissing('_old_input.mydata_subscription_key');
        $saved = AccountingClientMydataConnection::firstOrFail();
        $this->assertSame('fixture-user', $saved->username);
        $this->assertSame('fixture-key', $saved->subscription_key);
        $this->assertArrayNotHasKey('username', $saved->toArray());
        $this->assertArrayNotHasKey('subscription_key', $saved->toArray());
    }

    public function test_only_own_office_admins_can_open_or_submit(): void
    {
        Http::fake();
        $office = $this->office('own');
        $other = $this->office('other');
        $client = $office->accountingClients()->create(['name' => 'Client', 'vat_number' => '000000012']);
        $route = route('accounting.clients.mydata', $client);
        $this->get($route)->assertRedirect(route('login'));
        $this->actingAs($this->owner($other))->get($route)->assertNotFound();
        $this->put($route, [])->assertNotFound();
        $this->post($route, [])->assertNotFound();
        $this->actingAs($this->owner($office, 'member'))->get($route)->assertForbidden();
        $this->put($route, [])->assertForbidden();
        $this->post($route, [])->assertForbidden();
        $this->actingAs($this->owner($office, 'admin'))->get($route)->assertOk();
        Http::assertNothingSent();
        $this->assertDatabaseCount('accounting_client_mydata_connections', 0);
    }

    public function test_fetch_ignores_all_body_fields_and_only_uses_own_client_credentials_and_vat(): void
    {
        Http::fake([
            self::SANDBOX.'*' => Http::response('<RequestedDoc xmlns="http://www.aade.gr/myDATA/invoice/v1.0"><invoicesDoc/></RequestedDoc>', 200),
        ]);
        config(['mydata.sandbox' => ['enabled' => true, 'user' => 'global-user', 'key' => 'global-key', 'recipient' => '000000024']]);
        $office = $this->office('fetch');
        $client = $office->accountingClients()->create(['name' => 'Only client', 'vat_number' => '000000012']);
        $route = route('accounting.clients.mydata', $client);
        $this->actingAs($this->owner($office));
        $this->post($route)->assertOk()->assertViewHas('configured', false);
        Http::assertNothingSent();
        $this->put($route, ['mydata_username' => 'client-user', 'mydata_subscription_key' => 'client-key'])->assertRedirect($route);
        $this->post($route, [
            'entityVatNumber' => '000000024', 'mark' => '9999', 'dateFrom' => '01/01/2000',
            'url' => 'https://ignored.example.test/', 'mydata_username' => 'ignored-user',
        ])->assertOk()->assertViewHas('result.documents', [])->assertHeader('cache-control', 'no-store, private')
            ->assertDontSee('client-key')->assertDontSee('client-user');
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $params);

            return $request->method() === 'GET' && str_starts_with($request->url(), self::SANDBOX.'?')
                && $request->hasHeader('aade-user-id', 'client-user')
                && $request->hasHeader('ocp-apim-subscription-key', 'client-key')
                && $params['mark'] === '0' && $params['entityVatNumber'] === '000000012'
                && $params['dateFrom'] === now('Europe/Athens')->subDays(30)->format('d/m/Y');
        });

        $client->update(['vat_number' => '000000024']);
        $this->post($route)->assertOk()->assertViewHas('configured', false);
        $this->from($route)->put($route, ['mydata_username' => 'client-user'])
            ->assertRedirect($route)->assertSessionHasErrors('mydata_subscription_key');
        Http::assertSentCount(1);
    }

    public function test_production_requires_opt_in_and_isolates_credentials_and_never_imports(): void
    {
        $endpoint = 'https://mydatapi.aade.gr/myDATA/RequestDocs';
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Http::preventStrayRequests();
        Http::fake([
            $endpoint.'*' => Http::response('<RequestedDoc xmlns="http://www.aade.gr/myDATA/invoice/v1.0">'
                .'<cancelledInvoicesDoc><cancelledInvoice><invoiceMark> 12345 </invoiceMark></cancelledInvoice>'
                .'<cancelledInvoice><invoiceMark>12345</invoiceMark></cancelledInvoice>'
                .'<cancelledInvoice><invoiceMark>invalid</invoiceMark></cancelledInvoice></cancelledInvoicesDoc></RequestedDoc>', 200),
        ]);
        $office = $this->office('isolated');
        $client = $office->accountingClients()->create(['name' => 'Recipient', 'vat_number' => '000000012']);
        $sandbox = route('accounting.clients.mydata', ['client' => $client, 'environment' => 'sandbox']);
        $production = route('accounting.clients.mydata', ['client' => $client, 'environment' => 'production']);
        $this->actingAs($this->owner($office));
        $this->put($sandbox, ['mydata_username' => 'sandbox-user', 'mydata_subscription_key' => 'sandbox-key'])->assertRedirect($sandbox);
        $this->get($production)->assertNotFound();
        config(['mydata.client_environments.production.enabled' => true]);
        $this->post($production)->assertNotFound(); // Opt-in alone cannot enable production on test/demo.
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->app->instance('env', 'production');
        config(['app.debug' => true]);
        $this->post($production)->assertNotFound();
        config(['app.debug' => false, 'mydata.client_environments.production.endpoint' => $endpoint.'?wrong=1']);
        $this->post($production)->assertNotFound();
        Http::assertNothingSent();

        config(['mydata.client_environments.production.endpoint' => $endpoint]);
        $this->get($production)->assertOk()->assertViewHas('configured', false)->assertViewHas('environment', 'production');
        $this->from($production)->put($production, ['mydata_username' => 'sandbox-user'])
            ->assertRedirect($production)->assertSessionHasErrors('mydata_subscription_key');
        $this->put($production, ['mydata_username' => 'production-user', 'mydata_subscription_key' => 'production-key'])
            ->assertRedirect($production)->assertSessionHas('success');
        $this->post($production, ['environment' => 'sandbox'])->assertOk()
            ->assertViewHas('result.cancelledMarks', ['12345'])->assertViewHas('importError', false)->assertDontSee('production-key');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_starts_with($request->url(), $endpoint.'?')
            && $request->hasHeader('aade-user-id', 'production-user')
            && $request->hasHeader('ocp-apim-subscription-key', 'production-key'));
        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame('sandbox-key', AccountingClientMydataConnection::where('environment', 'sandbox')->sole()->subscription_key);
    }

    public function test_invalid_recipient_and_unsafe_environments_fail_closed(): void
    {
        Http::fake();
        $office = $this->office('invalid');
        $client = $office->accountingClients()->create(['name' => 'No VAT', 'vat_number' => '000000013']);
        $route = route('accounting.clients.mydata', $client);
        $this->actingAs($this->owner($office))->put($route, [
            'mydata_username' => 'fixture-user', 'mydata_subscription_key' => 'fixture-key',
        ])->assertRedirect($route)->assertSessionHas('error');
        $this->post($route)->assertOk()->assertViewHas('configured', false);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->app->instance('env', 'local');
        config(['app.debug' => true]);
        $this->get($route)->assertNotFound();
        $this->post($route)->assertNotFound();
        $this->app->instance('env', 'production');
        config(['app.debug' => false]);
        $this->get($route)->assertNotFound();
        $this->post($route)->assertNotFound();
        Http::assertNothingSent();
        $this->assertDatabaseCount('accounting_client_mydata_connections', 0);
    }
}
