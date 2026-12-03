<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\SoftoneConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_real_flow_checks_supplier_totals_and_lines_before_one_insert(): void
    {
        [$company, $user, $invoice, $fields] = $this->fixture();
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake();
        $this->setupCompany($user, false, ['purchase_form' => 'Fixture Purchases', 'purchase_quantity_field' => 'QTY1']);
        $fields['payment_id'] = '22';
        $fields['lines'][array_key_first($fields['lines'])]['vat_id'] = '15';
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
        [$calculate, $insert] = Http::recorded()
            ->filter(fn ($pair) => in_array($pair[0]['service'], ['calculate', 'setData'], true))
            ->map(fn ($pair) => $pair[0]->data())->values()->all();
        $this->assertSame('calculate', $calculate['service']);
        $this->assertSame('setData', $insert['service']);
        $this->assertSame(
            'PURDOC:NETAMNT,VATAMNT,SUMAMNT;ITELINES:MTRL,QTY1,PRICE,VAT,LINEVAL,VATAMNT,WHOUSE;'
                .'SRVLINES:MTRL,QTY1,PRICE,VAT,LINEVAL,VATAMNT;VATANAL:VAT,VAT_VAT_PERCNT',
            $calculate['LOCATEINFO'],
        );
        $this->assertArrayNotHasKey('LOCATEINFO', $insert);
        $this->assertSame($calculate['data'], $insert['data']);
        $this->assertSame('', $insert['KEY']);
        $this->assertSame('', $calculate['KEY']);
        $this->assertSame('PURDOC', $insert['OBJECT']);
        $this->assertSame('Fixture Purchases', $insert['FORM']);
        $this->assertSame($insert['FORM'], $calculate['FORM']);
        $this->assertSame(42, $insert['data']['PURDOC'][0]['TRDR']);
        $this->assertSame(22, $insert['data']['PURDOC'][0]['PAYMENT']);
        $this->assertSame(['MTRL' => 71, 'QTY1' => '2.0000', 'PRICE' => '50.00', 'VAT' => 15], $insert['data']['SRVLINES'][0]);
        $this->assertDatabaseHas('softone_transmissions', ['status' => 'sent', 'remote_id' => '988', 'simulated' => false]);
    }

    public function test_invalid_purchase_codes_are_rejected_without_http(): void
    {
        [$company, $user, $invoice, $fields] = $this->fixture();
        config(['softone.demo_company_id' => $company->id]);
        Http::preventStrayRequests();
        $this->setupCompany($user, true);
        $lineId = array_key_first($fields['lines']);
        $fields['payment_id'] = -1;
        $fields['lines'][$lineId]['vat_id'] = '24%';
        $this->post(route('invoices.softone.send', $invoice), $fields)
            ->assertSessionHasErrors(['payment_id', "lines.$lineId.vat_id"]);
        $this->assertDatabaseCount('softone_transmissions', 0);
        Http::assertNothingSent();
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
        Http::assertSent(fn (Request $r) => $r['service'] === 'calculate'
            && ! isset($r['data']['PURDOC'][0]['PAYMENT']) && ! isset($r['data']['SRVLINES'][0]['VAT'])
            && array_key_exists('QTY', $r['data']['SRVLINES'][0]));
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

    #[DataProvider('badCalculateLines')]
    public function test_unverified_lines_block_write_with_matching_header_totals(callable $change): void
    {
        [, $user, $invoice, $fields] = $this->fixture();
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake(changeCalculated: $change);
        $this->setupCompany($user);
        $fields['lines'][array_key_first($fields['lines'])]['vat_id'] = '15';
        $this->post('/company/softone/test')->assertSessionHas('success');
        $this->post(route('invoices.softone.send', $invoice), $fields)->assertSessionHas(
            'error', 'Το SoftOne δεν επιβεβαίωσε τις γραμμές (είδη, ποσότητες, τιμές, αξίες ή ΦΠΑ). Δεν έγινε καταχώρηση.',
        );
        Http::assertNotSent(fn (Request $r) => $r['service'] === 'setData');
        $this->assertDatabaseCount('softone_transmissions', 0);
    }

    public static function badCalculateLines(): array
    {
        return [
            'missing line table' => [function (array &$data) { unset($data['SRVLINES']); }],
            'different type' => [function (array &$data) { $data['ITELINES'] = $data['SRVLINES']; unset($data['SRVLINES']); }],
            'unexpected line' => [fn (array &$data) => $data['SRVLINES'][] = $data['SRVLINES'][0]],
            'wrong product mapping' => [fn (array &$data) => $data['SRVLINES'][0]['MTRL'] = 72],
            'precision lost by rounding quantity' => [fn (array &$data) => $data['SRVLINES'][0]['QTY'] = '2.00001'],
            'wrong unit price' => [fn (array &$data) => $data['SRVLINES'][0]['PRICE'] = '49.99'],
            'ambiguous localized decimal' => [fn (array &$data) => $data['SRVLINES'][0]['PRICE'] = '50,00'],
            'wrong row net' => [fn (array &$data) => $data['SRVLINES'][0]['LINEVAL'] = '100.01'],
            'wrong row VAT amount' => [fn (array &$data) => $data['SRVLINES'][0]['VATAMNT'] = '24.01'],
            'missing row VAT amount' => [function (array &$data) { unset($data['SRVLINES'][0]['VATAMNT']); }],
            'missing VAT analysis' => [function (array &$data) { unset($data['VATANAL']); }],
            'VAT ID is not a percent' => [function (array &$data) { $data['SRVLINES'][0]['VAT'] = '24'; $data['VATANAL'][0]['VAT'] = '24'; unset($data['VATANAL'][0]['VAT_VAT_PERCNT']); }],
            'ambiguous duplicate VAT code' => [fn (array &$data) => $data['VATANAL'][] = $data['VATANAL'][0]],
            'wrong VAT percent' => [fn (array &$data) => $data['VATANAL'][0]['VAT_VAT_PERCNT'] = '23.99'],
            'different explicitly selected VAT ID at same rate' => [function (array &$data) {
                $data['VATANAL'][0]['VAT'] = '16';
                $data['SRVLINES'][0]['VAT'] = '16';
            }],
        ];
    }

    public function test_swapped_line_vat_is_rejected_even_when_header_totals_agree(): void
    {
        [, $user, $invoice, $fields] = $this->fixture();
        $invoice->update(['subtotal' => 200, 'vat_total' => 37, 'grand_total' => 237]);
        $second = $invoice->lineItems()->create(['description' => 'Second synthetic service',
            'quantity' => 2, 'unit_price' => 50, 'line_total' => 100, 'vat_rate' => 13]);
        $fields['lines'][$second->id] = ['id' => 72, 'type' => 'service'];
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake(changeCalculated: function (array &$data) {
            $data['PURDOC'] = [['NETAMNT' => '200.00', 'VATAMNT' => '37.00', 'SUMAMNT' => '237.00']];
            $data['VATANAL'][] = ['VAT' => '16', 'VAT_VAT_PERCNT' => '13.00'];
            $data['SRVLINES'] = [
                ['MTRL' => '71', 'QTY' => '2', 'PRICE' => '50.0', 'LINEVAL' => '100', 'VAT' => '16', 'VATAMNT' => '13'],
                ['MTRL' => '72', 'QTY' => '2', 'PRICE' => '50.0', 'LINEVAL' => '100', 'VAT' => '15', 'VATAMNT' => '24'],
            ];
        });
        $this->setupCompany($user);
        $this->post('/company/softone/test')->assertSessionHas('success');
        $this->post(route('invoices.softone.send', $invoice), $fields)->assertSessionHas('error');
        Http::assertNotSent(fn (Request $r) => $r['service'] === 'setData');
        $this->assertDatabaseCount('softone_transmissions', 0);
    }

    public function test_matching_goods_and_service_lines_can_be_verified(): void
    {
        [, $user, $invoice, $fields] = $this->fixture();
        $invoice->update(['subtotal' => 200, 'vat_total' => 37, 'grand_total' => 237]);
        $second = $invoice->lineItems()->create(['description' => 'Second synthetic item',
            'quantity' => 2, 'unit_price' => 50, 'line_total' => 100, 'vat_rate' => 13]);
        $fields['lines'][$second->id] = ['id' => 72, 'type' => 'item'];
        config(['softone.endpoint' => self::ENDPOINT, 'softone.writes_enabled' => true]);
        $this->fake(changeCalculated: function (array &$data) {
            $data['PURDOC'] = [['NETAMNT' => '200.00', 'VATAMNT' => '37.00', 'SUMAMNT' => '237.00']];
            $data['ITELINES'] = [['MTRL' => 72, 'QTY' => 2.0, 'PRICE' => 50, 'LINEVAL' => 100,
                'VAT' => 16, 'VATAMNT' => 13, 'WHOUSE' => '7']];
            $data['VATANAL'][] = ['VAT' => '16', 'VAT_VAT_PERCNT' => '13.00'];
        });
        $this->setupCompany($user, extra: ['warehouse' => 7]);
        $this->post('/company/softone/test')->assertSessionHas('success');
        $this->post(route('invoices.softone.send', $invoice), $fields)->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r['service'] === 'setData');
        $this->assertDatabaseCount('softone_transmissions', 1);
    }

    private function fake(string $amount = '124.00', bool $fails = false, ?callable $changeCalculated = null): void
    {
        Http::preventStrayRequests()->fake([
            self::ENDPOINT => fn (Request $r) => match ($r['service']) {
                'login' => Http::response(['success' => true, 'clientID' => 'fixture-token']),
                'getData' => Http::response(['success' => true, 'data' => ['SUPPLIER' => [['AFM' => '012345678']]]]),
                'calculate' => $this->calculated($r, $amount, $changeCalculated),
                'setData' => $fails ? Http::response([], 504) : Http::response(['success' => true, 'id' => '988']),
            },
        ]);
    }

    private function calculated(Request $request, string $amount, ?callable $change)
    {
        $qty = array_key_exists('QTY1', $request['data']['SRVLINES'][0]) ? 'QTY1' : 'QTY';
        $data = [
            'PURDOC' => [['NETAMNT' => '100.00', 'VATAMNT' => '24.00', 'SUMAMNT' => $amount]],
            'SRVLINES' => [['MTRL' => '71', $qty => '2', 'PRICE' => '50.0', 'LINEVAL' => '100', 'VAT' => '15', 'VATAMNT' => '24']],
            'VATANAL' => [['VAT' => '15', 'VAT_VAT_PERCNT' => '24.00']],
        ];
        if ($change !== null) {
            $change($data);
        }

        return Http::response(['success' => true, 'data' => $data]);
    }
}
