<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MydataExpenseAiDraftTest extends TestCase
{
    use RefreshDatabase;

    private const LOCAL = 'http://127.0.0.1:11439/api/chat';

    private function fixture(): array
    {
        $company = Company::create(['name' => fake()->unique()->company(), 'email' => fake()->unique()->safeEmail(), 'is_active' => true]);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'owner']);
        $invoice = Invoice::create([
            'company_id' => $company->id, 'user_id' => $user->id, 'invoice_number' => 'PRIVATE-FIXTURE-ONLY',
            'issuer_name' => 'Private supplier name', 'issuer_vat' => 'EL123456783',
            'currency' => 'EUR', 'subtotal' => 100, 'vat_total' => 24, 'grand_total' => 124,
            'file_path' => 'synthetic-only.pdf',
        ]);
        $invoice->lineItems()->create(['description' => 'Web hosting', 'quantity' => 1, 'unit_price' => 60, 'line_total' => 60, 'vat_rate' => 24]);
        $invoice->lineItems()->create(['description' => 'Document scanner', 'quantity' => 1, 'unit_price' => 40, 'line_total' => 40, 'vat_rate' => 24]);

        return [$company, $user, $invoice];
    }

    public function test_preview_draft_is_local_and_never_invents_tax_codes(): void
    {
        [$company, $user, $invoice] = $this->fixture();
        config(['mydata.ai_draft' => true, 'softone.demo_company_id' => $company->id]);
        Http::preventStrayRequests()->fake([self::LOCAL => Http::response([
            'message' => ['content' => json_encode(['lines' => [
                ['position' => 2, 'kind' => 'possible_asset'], ['position' => 1, 'kind' => 'service'],
            ]])],
        ])]);

        $this->actingAs($user)->postJson(route('invoices.mydata.ai-draft', $invoice))->assertOk()
            ->assertHeader('cache-control', 'no-store, private')->assertExactJson(['status' => 'suggested', 'lines' => [
                ['position' => 1, 'kind' => 'service', 'category' => 'category2_3'],
                ['position' => 2, 'kind' => 'possible_asset', 'category' => null],
            ]]);
        Http::assertSent(fn (Request $request) => $request->url() === self::LOCAL
            && json_decode($request['messages'][1]['content'], true) === [
                ['position' => 1, 'description' => 'Web hosting'], ['position' => 2, 'description' => 'Document scanner'],
            ]);
        $this->assertSame('PRIVATE-FIXTURE-ONLY', $invoice->fresh()->invoice_number);
    }

    public function test_non_domestic_or_unclear_issuer_only_gets_descriptive_hints(): void
    {
        [$company, $user, $invoice] = $this->fixture();
        config(['mydata.ai_draft' => true, 'softone.demo_company_id' => $company->id]);
        Http::preventStrayRequests()->fake([self::LOCAL => Http::response([
            'message' => ['content' => json_encode(['lines' => [
                ['position' => 1, 'kind' => 'service'], ['position' => 2, 'kind' => 'possible_asset'],
            ]])],
        ])]);

        foreach (['DE123456789', 'US123456789', '123456783'] as $vat) {
            $invoice->update(['issuer_vat' => $vat]);
            $this->actingAs($user)->postJson(route('invoices.mydata.ai-draft', $invoice))->assertOk()
                ->assertJsonPath('lines.0.kind', 'service')->assertJsonPath('lines.0.category', null);
        }

        $invoice->update(['issuer_vat' => 'DE123456789']);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('data-issuer-region="eu"', false)
            ->assertSee('Ευρωπαϊκή Ένωση')->assertSee('Δεν προτείνεται αυτόματα κατηγορία myDATA.');
        $this->get(route('invoices.index'))->assertOk()->assertSee('issuerRegion', false);
        $invoice->update(['mydata_sandbox_type' => '5.1']);
        $this->get(route('invoices.index'))->assertOk()->assertSee('Πιστωτικό myDATA');
        $invoice->update(['mydata_sandbox_cancelled_at' => now()]);
        $this->get(route('invoices.index'))->assertOk()->assertSee('Ακυρώθηκε στο myDATA Sandbox');
    }

    public function test_unapproved_or_mismatched_invoice_cannot_invoke_the_model(): void
    {
        [$company, $user, $invoice] = $this->fixture();
        Http::preventStrayRequests()->fake();
        config(['mydata.ai_draft' => true]);
        $route = route('invoices.mydata.ai-draft', $invoice);
        $this->actingAs($user)->postJson($route)->assertUnprocessable();
        config(['softone.demo_company_id' => $company->id]);
        $client = $company->accountingClients()->create(['name' => 'Synthetic', 'vat_number' => '000000012']);
        $invoice->update(['accounting_client_id' => $client->id, 'customer_vat' => '000000024']);
        $this->actingAs($user)->postJson($route)->assertUnprocessable();
        $invoice->update(['customer_vat' => null]);
        $this->postJson($route)->assertUnprocessable();
        $other = User::factory()->create(['company_id' => Company::create(['name' => fake()->unique()->company(), 'email' => fake()->unique()->safeEmail(), 'is_active' => true])->id, 'role' => 'owner']);
        $this->actingAs($other)->postJson($route)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_invalid_or_duplicate_model_rows_are_discarded(): void
    {
        [$company, $user, $invoice] = $this->fixture();
        config(['mydata.ai_draft' => true, 'softone.demo_company_id' => $company->id]);
        Http::preventStrayRequests()->fake([self::LOCAL => Http::response([
            'message' => ['content' => '{"lines":[{"position":1,"kind":"service"},{"position":1,"kind":"goods"}]}'],
        ])]);
        $this->actingAs($user)->postJson(route('invoices.mydata.ai-draft', $invoice))
            ->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
    }
}
