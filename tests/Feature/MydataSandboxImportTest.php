<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Aade\MydataSandboxImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MydataSandboxImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_saves_structured_purchases_once_per_client_without_fabricating_a_file(): void
    {
        $office = Company::create(['name' => 'Fixture Office', 'email' => 'mydata-fixture@example.test', 'workspace_type' => 'accounting']);
        $user = User::factory()->create(['company_id' => $office->id, 'role' => 'owner']);
        $client = $office->accountingClients()->create(['name' => 'Fixture client', 'vat_number' => '000000012']);
        $draft = [
            'mark' => '400000000000001', 'number' => 'DEMO-1', 'date' => '2026-12-03', 'supplier' => 'Fixture Issuer',
            'issuerVat' => '000000024', 'net' => '10.00', 'vat' => '2.40', 'gross' => '12.40',
            'lines' => [['3', '10.00', '2.40']], 'partialLines' => false,
        ];
        $this->actingAs($user);
        $service = app(MydataSandboxImport::class);
        $first = $service->store($client, $user, [$draft]);
        $again = $service->store($client, $user, [$draft]);

        $this->assertSame(1, $first['imported']);
        $this->assertSame(0, $again['imported']);
        $this->assertSame(1, $again['existing']);
        $this->assertSame($first['links'], $again['links']);
        $this->assertDatabaseCount('invoices', 1);
        $invoice = Invoice::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($client->id, $invoice->accounting_client_id);
        $this->assertNull($invoice->fileDisk());
        $this->assertSame(3, (int) $invoice->lineItems()->firstOrFail()->mydata_line_number);
        $this->assertSame('2.40', $invoice->lineItems()->firstOrFail()->mydata_line_vat);
        $this->assertSame(1, $service->store($client, $user, [['partialLines' => true] + $draft])['skipped']);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_explicit_cancellation_connects_a_new_mark_and_keeps_old_data(): void
    {
        $office = Company::create(['name' => 'Revision Office', 'email' => 'revision-fixture@example.test', 'workspace_type' => 'accounting']);
        $user = User::factory()->create(['company_id' => $office->id, 'role' => 'owner']);
        $client = $office->accountingClients()->create(['name' => 'Fixture client', 'vat_number' => '000000012']);
        $other = $office->accountingClients()->create(['name' => 'Other client', 'vat_number' => '000000024']);
        $original = [
            'mark'=>'400000000000001', 'number'=>'DEMO-1', 'date'=>'2026-12-03', 'supplier'=>'Fixture Issuer',
            'type'=>'2.1', 'uid'=>str_repeat('a', 40), 'net'=>'10.00', 'vat'=>'2.40', 'gross'=>'12.40',
            'lines'=>[['1','10.00','2.40']], 'partialLines'=>false,
        ];
        $this->actingAs($user);
        $service = app(MydataSandboxImport::class);
        $service->store($client, $user, [$original]);
        $service->store($other, $user, [$original]);
        $replacement = ['mark'=>'400000000000002', 'gross'=>'24.80', 'net'=>'20.00', 'vat'=>'4.80', 'lines'=>[['1','20.00','4.80']]] + $original;
        $version = $service->store($client, $user, [$replacement], [$original['mark']]);
        $this->assertSame(1, $version['imported']);
        $this->assertSame(1, $version['cancelled']);
        $this->assertSame(1, $version['linked']);
        $prior = Invoice::withoutGlobalScopes()->where('accounting_client_id', $client->id)
            ->where('mydata_sandbox_mark', $original['mark'])->firstOrFail();
        $this->assertNotNull($prior->mydata_sandbox_cancelled_at);
        $this->assertSame($replacement['mark'], $prior->mydata_sandbox_replaced_by);
        $this->assertSame('12.40', $prior->grand_total);
        $this->assertDatabaseHas('invoices', ['accounting_client_id' => $other->id, 'mydata_sandbox_mark' => $original['mark'], 'mydata_sandbox_cancelled_at' => null]);
        $this->assertSame(0, $service->store($client, $user, [], [$original['mark']])['cancelled']);

        $credit = ['mark'=>'400000000000003', 'type'=>'5.1', 'uid'=>str_repeat('b', 40), 'correlated'=>[$replacement['mark']]] + $original;
        $service->store($client, $user, [$credit]);
        $saved = Invoice::withoutGlobalScopes()->where('mydata_sandbox_mark', $credit['mark'])->firstOrFail();
        $this->assertSame('5.1', $saved->mydata_sandbox_type);
        $this->assertSame([$replacement['mark']], $saved->mydata_sandbox_correlated);
        $this->assertDatabaseCount('invoices', 4);
    }

    public function test_demo_reset_requires_confirmation_and_leaves_other_invoices_in_place(): void
    {
        $office = Company::create(['name' => 'Reset Office', 'email' => 'reset-fixture@example.test', 'workspace_type' => 'accounting']);
        $user = User::factory()->create(['company_id' => $office->id, 'role' => 'owner']);
        $client = $office->accountingClients()->create(['name' => 'Fixture client', 'vat_number' => '000000012']);
        config(['app.debug' => false, 'softone.demo_company_id' => $office->id]);
        $this->actingAs($user);
        $mark = '400000000000001';
        app(MydataSandboxImport::class)->store($client, $user, [[
            'mark'=>$mark, 'number'=>'DEMO-1', 'date'=>'2026-12-03', 'supplier'=>'Fixture Issuer',
            'type'=>'2.1', 'net'=>'10.00', 'vat'=>'2.40', 'gross'=>'12.40',
            'lines'=>[['1','10.00','2.40']], 'partialLines'=>false,
        ]]);
        $normal = Invoice::create(['company_id'=>$office->id, 'user_id'=>$user->id, 'accounting_client_id'=>$client->id,
            'issuer_name'=>'Upload fixture', 'file_path'=>'test-only.pdf']);
        $url = route('accounting.clients.mydata.reset-demo', ['client'=>$client->id]);
        $this->post($url)->assertSessionHasErrors('confirm_local_sandbox_reset');
        $this->assertDatabaseHas('invoices', ['mydata_sandbox_mark'=>$mark]);
        $this->post($url, ['confirm_local_sandbox_reset'=>1])->assertRedirect();
        $this->assertDatabaseMissing('invoices', ['mydata_sandbox_mark'=>$mark]);
        $this->assertDatabaseHas('invoices', ['id'=>$normal->id, 'file_path'=>'test-only.pdf']);
    }
}
