<?php

namespace Tests\Feature;

use App\Exceptions\InvoiceExtractionException;
use App\Models\Company;
use App\Models\InvoiceUsage;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TrialEntitlement;
use App\Models\User;
use App\Services\ClaudeInvoiceExtractor;
use App\Services\DemoInvoiceSample;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountingContractLimitsTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $contract = []): array
    {
        $company = Company::create([
            'name' => fake()->company(), 'email' => fake()->unique()->safeEmail(), 'is_active' => true,
            'workspace_type' => 'accounting',
        ]);
        $company->forceFill($contract)->save();

        return [$company, User::factory()->create(['company_id' => $company->id, 'role' => 'owner'])];
    }

    public function test_office_limit_override_blocks_new_clients_but_keeps_existing_records(): void
    {
        [$company, $owner] = $this->fixture(['accounting_client_limit_override' => 1]);
        [$other] = $this->fixture();
        $other->accountingClients()->create(['name' => 'Synthetic Other Client']);
        $this->actingAs($owner)->post('/accounting/clients', ['name' => 'Synthetic Client One'])
            ->assertRedirect(route('accounting.clients.index'))->assertSessionHas('success');
        $this->post('/accounting/clients', ['name' => 'Synthetic Client Two'])
            ->assertRedirect(route('accounting.clients.index'))->assertSessionHas('error');
        $this->get('/accounting/clients')->assertOk()->assertViewHas('clientLimit', 1)
            ->assertViewHas('clientSlotsRemaining', 0)->assertViewHas('clientLimitReached', true)
            ->assertSee('Synthetic Client One')->assertDontSee('Synthetic Client Two')->assertDontSee('Synthetic Other Client');
        $this->assertSame(1, $company->accountingClients()->count());
    }

    public function test_active_plan_cap_is_fallback_but_explicit_zero_and_null_are_distinct(): void
    {
        [$company, $owner] = $this->fixture();
        $plan = Plan::create(['name' => 'Fixture', 'slug' => 'fixture', 'price' => 0, 'invoice_limit' => 30,
            'accounting_client_limit' => 1, 'is_active' => true, 'features' => []]);
        $subscription = Subscription::create(['company_id' => $company->id, 'plan_id' => $plan->id,
            'status' => Subscription::STATUS_ACTIVE, 'current_period_start' => now(), 'current_period_end' => now()->addMonth()]);
        $this->assertSame(1, $company->fresh()->accountingClientLimit());

        $company->forceFill(['accounting_client_limit_override' => 0])->save();
        $this->actingAs($owner)->post('/accounting/clients', ['name' => 'Blocked'])
            ->assertSessionHas('error');
        $this->assertSame(0, $company->accountingClients()->count());

        $company->forceFill(['accounting_client_limit_override' => null])->save();
        $this->post('/accounting/clients', ['name' => 'Allowed'])->assertSessionHas('success');
        $this->post('/accounting/clients', ['name' => 'Plan full'])->assertSessionHas('error');

        $subscription->update(['status' => Subscription::STATUS_CANCELED]);
        $this->assertNull($company->fresh()->accountingClientLimit());
        $this->post('/accounting/clients', ['name' => 'No configured cap'])->assertSessionHas('success');
    }

    public function test_super_admin_sets_or_removes_limits_without_subscription_or_charge(): void
    {
        [$company, $owner] = $this->fixture();
        $super = User::factory()->create(['is_super_admin' => true]);
        $path = route('admin.companies.update', $company);
        $values = ['name' => $company->name, 'is_active' => '1', 'accounting_client_limit_override' => 0,
            'accounting_invoice_limit_override' => 7, 'accounting_contract_reference' => 'Synthetic reference'];

        $this->mock(StripeService::class);
        $this->actingAs($owner)->put($path, $values)->assertForbidden();
        $this->put(route('company.settings.update'), $values)->assertRedirect();
        $this->assertFalse($company->fresh()->hasManualInvoiceContract());

        $this->actingAs($super)->put($path, $values)->assertRedirect(route('admin.companies.index'));
        $current = $company->fresh();
        $this->assertTrue($current->hasManualInvoiceContract());
        $this->assertTrue($current->hasInvoiceEntitlement());
        $this->assertFalse($current->hasActiveSubscription());
        $this->assertSame(7, $current->invoiceLimit());
        $this->assertSame(0, $current->accountingClientLimit());
        $this->assertDatabaseCount('subscriptions', 0);
        $this->get(route('admin.companies.edit', $company))->assertOk()->assertSee('Synthetic reference');

        $values['accounting_invoice_limit_override'] = 0;
        $this->put($path, $values)->assertSessionHasErrors('accounting_invoice_limit_override');
        $values['accounting_invoice_limit_override'] = '';
        $values['accounting_client_limit_override'] = '';
        $this->put($path, $values)->assertRedirect();
        $this->assertFalse($company->fresh()->hasManualInvoiceContract());
        $this->assertNull($company->fresh()->accountingClientLimit());
    }

    public function test_manual_monthly_web_upload_reserves_and_releases_without_using_trial(): void
    {
        [$company, $owner] = $this->fixture(['accounting_invoice_limit_override' => 1]);
        $client = $company->accountingClients()->create(['name' => 'Synthetic Client']);
        $trial = TrialEntitlement::startFor($company);
        $this->assertNull($company->fresh()->governingTrial());
        config(['softone.demo_company_id' => null, 'softone.unlimited_preview_upload_user_id' => null]);
        Storage::fake('local');
        Notification::fake();
        $this->mock(ClaudeInvoiceExtractor::class, function ($mock) {
            $mock->shouldReceive('extract')->once()->ordered()->andThrow(new InvoiceExtractionException('Synthetic failure'));
            $mock->shouldReceive('extract')->once()->ordered()->andReturn(DemoInvoiceSample::fields());
        });
        $upload = fn () => $this->from(route('invoices.create', ['client' => $client->id]))->post('/invoices', [
            'accounting_client_id' => $client->id,
            'invoice_files' => [UploadedFile::fake()->create('fixture.pdf', 5, 'application/pdf')],
        ]);

        $this->actingAs($owner);
        $upload()->assertSessionHasErrors('invoice_files');
        $this->assertSame(0, InvoiceUsage::sole()->count);
        $upload()->assertSessionHas('success');
        $upload()->assertSessionHas('error');
        $this->assertSame(1, InvoiceUsage::sole()->count);
        $this->assertSame(0, $trial->fresh()->invoices_used);
        $this->assertDatabaseCount('invoices', 1);
        $this->get('/accounting/clients')->assertOk()->assertViewHas('invoiceLimit', 1)
            ->assertViewHas('invoiceUsed', 1)->assertViewHas('unlimitedPreviewUploads', false);
    }

    public function test_designated_private_preview_upload_does_not_count_against_manual_monthly_cap(): void
    {
        [$company, $owner] = $this->fixture(['accounting_invoice_limit_override' => 1]);
        $client = $company->accountingClients()->create(['name' => 'Synthetic Preview Client']);
        config(['softone.demo_company_id' => $company->id, 'softone.unlimited_preview_upload_user_id' => $owner->id]);
        Storage::fake('local')->put('demo-softone/synthetic-invoice.pdf', '%PDF-1.4 synthetic bytes');
        $this->actingAs($owner)->post('/invoices', [
            'accounting_client_id' => $client->id, 'use_demo_sample' => '1',
        ])->assertSessionHas('success');
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_usage', 0);
        $this->get('/accounting/clients')->assertOk()->assertViewHas('unlimitedPreviewUploads', true)->assertViewHas('invoiceLimit', null);
    }
}
