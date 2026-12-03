<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\SoftoneTransmission;
use App\Services\SoftoneInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceCsvExportTest extends TestCase
{
    use RefreshDatabase;

    private function owner(string $number, string $type = 'accounting'): User
    {
        $company = Company::create(['name' => 'Office '.$number, 'email' => $number.'@example.test', 'workspace_type' => $type]);

        return User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);
    }

    private function invoice(User $owner, array $fields = []): Invoice
    {
        return Invoice::withoutGlobalScopes()->create($fields + [
            'company_id' => $owner->company_id, 'user_id' => $owner->id, 'issuer_name' => 'Test Supplier',
            'file_path' => 'fixture.pdf', 'currency' => 'EUR', 'subtotal' => 100, 'vat_total' => 24, 'grand_total' => 124,
        ]);
    }

    private function cells(TestResponse $response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, substr($content, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, 0, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    public function test_export_is_private_and_filters_by_company_client_and_search(): void
    {
        $owner = $this->owner('one');
        $another = $this->owner('two');
        $client = $owner->company->accountingClients()->create(['name' => 'Client One']);
        $sibling = $owner->company->accountingClients()->create(['name' => 'Client Two']);
        $foreign = $another->company->accountingClients()->create(['name' => 'Other tenant']);
        $this->invoice($owner, ['accounting_client_id' => $client->id, 'invoice_number' => 'TARGET-first']);
        $this->invoice($owner, ['accounting_client_id' => $client->id, 'invoice_number' => 'NO MATCH']);
        $this->invoice($owner, ['accounting_client_id' => $sibling->id, 'invoice_number' => 'TARGET-sibling']);
        $this->invoice($another, ['accounting_client_id' => $foreign->id, 'invoice_number' => 'TARGET-foreign']);
        $this->invoice($owner, ['accounting_client_id' => $client->id, 'invoice_number' => 'TARGET-latest']);

        $this->get(route('invoices.export'))->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('invoices.export', ['client' => $foreign->id]))->assertNotFound();
        $this->get(route('invoices.export', ['client' => ['x']]))->assertNotFound();

        $response = $this->get(route('invoices.export', ['client' => $client->id, 'q' => ' TARGET ']))
            ->assertOk()->assertDownload('invoiceai-parastatika.csv')
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $rows = $this->cells($response);
        $this->assertCount(3, $rows);
        $this->assertSame(['TARGET-latest', 'TARGET-first'], array_column(array_slice($rows, 1), 0));
        $this->assertSame('Client One', $rows[1][2]);
        $this->assertMatchesRegularExpression('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', $rows[1][4]);
        $this->assertSame('Ανέβηκε', $rows[1][5]);
        $this->assertSame('', $rows[1][7]);
    }

    public function test_export_protects_formula_prefixes_and_distinguishes_erp_from_processing(): void
    {
        $owner = $this->owner('formula');
        config(['softone.demo_company_id' => null]);
        $client = $owner->company->accountingClients()->create(['name' => '  +Client']);
        $invoice = $this->invoice($owner, [
            'accounting_client_id' => $client->id,
            'invoice_number' => '=1+2',
            'issuer_name' => "\t\u{200B}@Demo; \"quoted\"",
        ]);
        $invoice->lineItems()->create(['description' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100, 'vat_rate' => 24]);
        SoftoneTransmission::create([
            'company_id' => $owner->company_id, 'invoice_id' => $invoice->id, 'user_id' => $owner->id,
            'fingerprint' => SoftoneInvoice::fingerprint($invoice), 'status' => 'unknown', 'simulated' => false,
        ]);

        $rows = $this->cells($this->actingAs($owner)->get(route('invoices.export'))->assertOk());
        $this->assertSame("'=1+2", $rows[1][0]);
        $this->assertSame("'\t\u{200B}@Demo; \"quoted\"", $rows[1][1]);
        $this->assertSame("'  +Client", $rows[1][2]);
        $this->assertSame('Αναλύθηκε', $rows[1][5]);
        $this->assertSame('', $rows[1][6]); // The office's ERP record must not leak to a client.
        $this->assertSame('124,00 €', $rows[1][7]);
        $this->assertSame('Σύνολο', $rows[1][8]);
    }

    public function test_company_export_recognizes_same_invoice_after_reupload(): void
    {
        $owner = $this->owner('erp-history', 'business');
        $original = $this->invoice($owner, ['invoice_number' => 'REUPLOAD-1']);
        $copy = $this->invoice($owner, ['invoice_number' => 'REUPLOAD-1']);
        $this->assertSame(SoftoneInvoice::fingerprint($original), SoftoneInvoice::fingerprint($copy));
        SoftoneTransmission::create([
            'company_id' => $owner->company_id, 'invoice_id' => null, 'user_id' => $owner->id,
            'fingerprint' => SoftoneInvoice::fingerprint($original), 'status' => 'unknown', 'simulated' => false,
        ]);
        $rows = $this->cells($this->actingAs($owner)->get(route('invoices.export'))->assertOk());
        $this->assertSame('Αποστολή χωρίς επιβεβαίωση', $rows[1][5]);
    }

    public function test_business_cannot_apply_a_client_filter_and_orphan_super_admin_cannot_export(): void
    {
        $business = $this->owner('business', 'business');
        $this->actingAs($business)->get(route('invoices.export', ['client' => 1]))->assertNotFound();

        $unscoped = User::factory()->create(['company_id' => null, 'is_super_admin' => true]);
        $this->actingAs($unscoped)->get(route('invoices.export'))->assertForbidden();
    }
}
