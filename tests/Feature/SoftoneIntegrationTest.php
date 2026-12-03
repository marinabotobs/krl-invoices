<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\SoftoneConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SoftoneIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fixture.oncloud.gr/s1services';

    private function fixture(): array
    {
        $company = Company::create(['name' => 'SoftOne Fixture', 'email' => fake()->unique()->safeEmail(), 'is_active' => true]);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);
        $invoice = Invoice::create([
            'company_id' => $company->id, 'user_id' => $user->id, 'invoice_number' => 'A-1042',
            'invoice_date' => '2026-12-01', 'issuer_name' => 'Synthetic Supplier', 'issuer_vat' => 'EL012345678',
            'currency' => 'EUR', 'subtotal' => 100, 'vat_total' => 24, 'grand_total' => 124,
            'file_path' => 'test-invoices/synthetic.pdf', 'original_filename' => 'synthetic.pdf',
        ]);
        $line = $invoice->lineItems()->create(['description' => 'Synthetic service', 'quantity' => 2, 'unit_price' => 50, 'line_total' => 100, 'vat_rate' => 24]);

        return [$company, $user, $invoice, ['confirmed' => '1', 'supplier_id' => 42, 'lines' => [$line->id => ['id' => 71, 'type' => 'service']]]];
    }

    private function setupCompany(User $user, bool $demo = false, array $extra = []): void
    {
        $options = [
            'enabled' => '1', 'app_id' => 2001, 'erp_company' => 1000, 'branch' => 1000,
            'module' => 0, 'ref_id' => 1, 'series' => 7021, 'currency_id' => 100,
        ];
        if (! $demo) {
            $options += ['username' => 'fixture-user', 'password' => 'fixture-secret'];
        }
        $this->actingAs($user)->from('/company/softone')
            ->put('/company/softone', $extra + $options)->assertSessionHas('success');
    }

    public function test_demo_works_and_never_uses_http_or_sends_twice(): void
    {
        [$company, $user, $invoice, $fields] = $this->fixture();
        config(['softone.demo_company_id' => $company->id]);
        Http::preventStrayRequests();
        $url = route('invoices.softone.send', $invoice);
        $this->actingAs($user)->post($url, $fields)->assertSessionHas('error');
        $this->setupCompany($user, true);
        $this->post($url, $fields)->assertSessionHas('success');
        $this->post($url, $fields)->assertSessionHas('error');
        $this->assertDatabaseCount('softone_transmissions', 1);
        $this->assertDatabaseHas('softone_transmissions', ['invoice_id' => $invoice->id, 'simulated' => true, 'status' => 'sent']);
        Http::assertNothingSent();
    }

    public function test_member_and_other_company_cannot_send_or_read_connection(): void
    {
        [, , $invoice, $fields] = $this->fixture();
        $outsider = User::factory()->create(['company_id' => Company::create(['name' => 'SoftOne Fixture', 'email' => fake()->unique()->safeEmail(), 'is_active' => true])->id, 'role' => 'owner']);
        Http::preventStrayRequests();
        $this->actingAs($outsider)->post(route('invoices.softone.send', $invoice), $fields)->assertNotFound();
        $member = User::factory()->create(['company_id' => $invoice->company_id, 'role' => 'member']);
        $this->actingAs($member)->get('/company/softone')->assertForbidden();
        $this->post(route('invoices.softone.send', $invoice), $fields)->assertForbidden();
        $this->assertDatabaseCount('softone_transmissions', 0);
    }

    public function test_real_flow_checks_supplier_and_totals_before_one_insert(): void
    {
        [$company, $user, $invoice, $fields] = $this->fixture();
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake();
        $this->setupCompany($user, false, ['purchase_form' => 'Fixture Purchases']);
        $stored = SoftoneConnection::where('company_id', $company->id)->firstOrFail();
        $this->assertStringNotContainsString('fixture-secret', $stored->getRawOriginal('credentials'));
        $this->get('/company/softone')->assertOk()->assertSee(self::ENDPOINT)->assertSee('Fixture Purchases')->assertDontSee('fixture-secret');
        $url = route('invoices.softone.send', $invoice);
        $this->post($url, $fields)->assertSessionHas('error');
        Http::assertNothingSent();
        $this->post('/company/softone/test')->assertSessionHas('success');
        $this->post($url, $fields)->assertSessionHas('success');
        $this->post($url, $fields)->assertSessionHas('error');
        Http::assertSentCount(5);
        Http::assertSent(fn (Request $r) => $r['service'] === 'setData' && $r['OBJECT'] === 'PURDOC'
            && ! isset($r['KEY']) && $r['data']['PURDOC'][0]['TRDR'] === 42
            && $r['data']['SRVLINES'][0]['MTRL'] === 71 && $r['data']['SRVLINES'][0]['PRICE'] === '50.00');
        Http::assertSent(fn (Request $r) => $r['service'] === 'calculate' && $r['FORM'] === 'Fixture Purchases');
        Http::assertSent(fn (Request $r) => $r['service'] === 'setData' && $r['FORM'] === 'Fixture Purchases');
        $this->assertDatabaseHas('softone_transmissions', ['status' => 'sent', 'remote_id' => '988', 'simulated' => false]);
    }

    public function test_totals_mismatch_blocks_writes(): void
    {
        [, $user, $invoice, $fields] = $this->fixture();
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake('124.01');
        $this->setupCompany($user);
        $this->post('/company/softone/test')->assertSessionHas('success');
        $url = route('invoices.softone.send', $invoice);
        $this->post($url, $fields)->assertSessionHas('error');
        Http::assertNotSent(fn (Request $r) => $r['service'] === 'setData');
        $this->assertDatabaseCount('softone_transmissions', 0);

    }

    public function test_uncertain_write_is_recorded_and_cannot_be_retried(): void
    {
        [, $user, $invoice, $fields] = $this->fixture();
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake('124.00', true);
        $this->setupCompany($user);
        $this->post('/company/softone/test')->assertSessionHas('success');
        $url = route('invoices.softone.send', $invoice);
        $this->post($url, $fields)->assertSessionHas('error');
        $this->assertDatabaseHas('softone_transmissions', ['status' => 'unknown']);
        Http::assertSentCount(5);
        $this->post($url, $fields)->assertSessionHas('error');
        Http::assertSentCount(5);
    }

    private function fake(string $amount = '124.00', bool $fails = false): void
    {
        Http::preventStrayRequests()->fake([
            self::ENDPOINT => fn (Request $r) => match ($r['service']) {
                'login' => Http::response(['success' => true, 'clientID' => 'fixture-token']),
                'getData' => Http::response(['success' => true, 'data' => ['SUPPLIER' => [['AFM' => '012345678']]]]),
                'calculate' => Http::response(['success' => true, 'data' => ['PURDOC' => [['NETAMNT' => '100.00', 'VATAMNT' => '24.00', 'SUMAMNT' => $amount]]]]),
                'setData' => $fails ? Http::response([], 504) : Http::response(['success' => true, 'id' => '988']),
            },
        ]);
    }
}
