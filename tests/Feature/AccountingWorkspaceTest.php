<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function office(string $name): Company
    {
        return Company::create(['name' => $name, 'email' => $name.'@example.test', 'workspace_type' => 'accounting']);
    }

    public function test_customer_cannot_be_read_or_selected_by_another_office(): void
    {
        $company = $this->office('Office A');
        $own = $company->accountingClients()->create(['name' => 'Own client']);
        $foreign = $this->office('Office B')->accountingClients()->create(['name' => 'Foreign client']);
        $owner = User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);

        $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('accounting.clients.index'));
        $this->get('/accounting/clients')->assertOk()->assertSee('Own client')->assertDontSee('Foreign client');
        $this->get('/invoices/create')->assertRedirect(route('accounting.clients.index'));
        $this->get('/invoices/create?client='.$own->id)->assertOk()->assertSee('Own client');
        $this->get('/invoices/create?client='.$foreign->id)->assertNotFound();
        $this->get('/invoices?client='.$foreign->id)->assertNotFound();
        $this->post('/invoices', ['accounting_client_id' => $foreign->id])->assertNotFound();
        $this->from('/invoices/create?client='.$own->id)->post('/invoices')->assertSessionHasErrors('accounting_client_id');
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_client_filter_does_not_mix_invoices_and_members_cannot_add_clients(): void
    {
        $company = $this->office('Office');
        $one = $company->accountingClients()->create(['name' => 'Client One']);
        $two = $company->accountingClients()->create(['name' => 'Client Two']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'member']);
        foreach ([$one, $two] as $i => $client) {
            Invoice::create(['company_id' => $company->id, 'user_id' => $user->id, 'accounting_client_id' => $client->id,
                'issuer_name' => 'Fixture ISSUER '.($i + 1), 'file_path' => 'test-invoice-'.$i.'.pdf']);
        }

        $this->actingAs($user)->get('/invoices?client='.$one->id)->assertOk()
            ->assertSee('Fixture ISSUER 1')->assertDontSee('Fixture ISSUER 2');
        $this->post('/accounting/clients', ['name' => 'New client'])->assertForbidden();
    }
    public function test_owner_can_add_a_client_and_find_it_across_the_directory(): void
    {
        $company = $this->office('Search Office');
        $owner = User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);
        foreach (range(1, 25) as $index) {
            $company->accountingClients()->create(['name' => sprintf('Fixtures %02d', $index)]);
        }

        $this->actingAs($owner)->post('/accounting/clients', ['name' => 'Zed Synthetic', 'vat_number' => '000000099'])
            ->assertRedirect(route('accounting.clients.index'));
        $this->get('/accounting/clients')->assertOk()->assertDontSee('Zed Synthetic');
        $this->get('/accounting/clients?q=000000099')->assertOk()->assertSee('Zed Synthetic')->assertDontSee('Fixtures 01');
        $this->get('/accounting/clients?q=Zed')->assertOk()->assertSee('Zed Synthetic');
    }
    public function test_wrong_recipient_is_flagged_and_cannot_open_an_expense_draft(): void
    {
        $company = $this->office('Recipient Office');
        $client = $company->accountingClients()->create(['name' => 'Recipient Client', 'vat_number' => '000000123']);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);
        $invoice = Invoice::create(['company_id' => $company->id, 'user_id' => $user->id, 'accounting_client_id' => $client->id,
            'issuer_name' => 'Fixture supplier', 'customer_vat' => 'EL000000999', 'grand_total' => '100', 'file_path' => 'fixture.pdf']);
        $invoice->lineItems()->create(['description' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100]);
        $this->actingAs($user)->get('/invoices?client='.$client->id)->assertOk()->assertSee('Χρειάζεται έλεγχο');
        $this->get('/invoices/'.$invoice->id)->assertOk()
            ->assertSee('Το ΑΦΜ λήπτη που διαβάστηκε δεν συμφωνεί')
            ->assertDontSee('data-invoiceai-mydata-expense', false);
        $invoice->update(['customer_vat' => 'EL000000123']);
        $this->get('/invoices/'.$invoice->id)->assertOk()->assertSee('data-invoiceai-mydata-expense', false);
    }
}
