<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MydataSandboxTest extends TestCase
{
    use RefreshDatabase;

    private const SANDBOX = 'https://mydataapidev.aade.gr/RequestDocs';

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();

        return $user;
    }

    private function configure(): void
    {
        config(['mydata.sandbox' => ['enabled' => true, 'user' => 'sandbox-fixture-user', 'key' => 'sandbox-fixture-key', 'recipient' => '000000012']]);
    }

    public function test_admin_only_and_disconnected_until_sandbox_is_configured(): void
    {
        Http::preventStrayRequests()->fake();
        $this->actingAs(User::factory()->create())->get('/admin/mydata/sandbox')->assertForbidden();
        $this->actingAs($this->admin())->post('/admin/mydata/sandbox')->assertOk()->assertSee('Εκκρεμούν κωδικοί');
        Http::assertNothingSent();
    }

    public function test_follows_official_sandbox_schema_and_filters_to_one_recipient(): void
    {
        $this->configure();
        $entry = static fn ($recipient, $type, $mark) => "<invoice><issuer><vatNumber>000000024</vatNumber><country>GR</country></issuer>
            <counterpart><vatNumber>$recipient</vatNumber><country>GR</country></counterpart><mark>$mark</mark>
            <invoiceHeader><series>A</series><aa>1</aa><issueDate>2026-12-01</issueDate><invoiceType>$type</invoiceType><currency>EUR</currency></invoiceHeader>
            <invoiceDetails><lineNumber>1</lineNumber><netValue>10.00</netValue><vatAmount>2.40</vatAmount></invoiceDetails>
            <invoiceSummary><totalNetValue>10.00</totalNetValue><totalVatAmount>2.40</totalVatAmount><totalGrossValue>12.40</totalGrossValue></invoiceSummary></invoice>";
        $fixture = '<RequestedDoc xmlns="http://www.aade.gr/myDATA/invoice/v1.0"><continuationToken><nextRowKey>fixture-cursor</nextRowKey></continuationToken><invoicesDoc>'
            .$entry('000000012', '1.1', '123456789012345')
            .$entry('000000012', '1.1', '999999991')
            .$entry('000000012', '1.2', '999999992')
            .$entry('000000024', '1.1', '999999993')
            .'</invoicesDoc><cancelledInvoicesDoc><cancelledInvoice><invoiceMark>999999991</invoiceMark></cancelledInvoice></cancelledInvoicesDoc></RequestedDoc>';
        Http::preventStrayRequests()->fake([self::SANDBOX.'*' => Http::response($fixture, 200, ['Content-Type' => 'application/xml'])]);
        $this->actingAs($this->admin())->get('/admin/mydata/sandbox')->assertOk()->assertSee('Λήψη από την ΑΑΔΕ Sandbox');
        Http::assertNothingSent();
        $this->post('/admin/mydata/sandbox', ['entityVatNumber' => '000000024'])->assertOk()
            ->assertHeader('cache-control', 'no-store, private')
            ->assertSee('123456789012345')->assertSee('Γραμμή 1')->assertSee('πρώτο τμήμα')
            ->assertDontSee('999999991')->assertDontSee('999999992')->assertDontSee('999999993')
            ->assertDontSee('sandbox-fixture-user')->assertDontSee('sandbox-fixture-key');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_starts_with($request->url(), self::SANDBOX.'?')
            && str_contains($request->url(), 'entityVatNumber=000000012')
            && $request->hasHeader('aade-user-id', 'sandbox-fixture-user')
            && $request->hasHeader('ocp-apim-subscription-key', 'sandbox-fixture-key'));
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_accepts_the_sandbox_serialized_xml_envelope(): void
    {
        $this->configure();
        $xml = '<RequestedDoc xmlns="http://www.aade.gr/myDATA/invoice/v1.0"><invoicesDoc/></RequestedDoc>';
        $wrapper = '<string xmlns="http://schemas.microsoft.com/2003/10/Serialization/">'
            .htmlspecialchars($xml, ENT_XML1, 'UTF-8').'</string>';
        Http::preventStrayRequests()->fake([self::SANDBOX.'*' => Http::response($wrapper, 200, ['Content-Type' => 'application/xml'])]);
        $this->actingAs($this->admin())->post('/admin/mydata/sandbox')->assertOk()
            ->assertSee('Δεν βρέθηκαν τιμολόγια')->assertDontSee('Δεν επιβεβαιώθηκε λήψη');
        Http::assertSentCount(1);
    }
}
