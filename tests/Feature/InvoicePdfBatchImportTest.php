<?php

namespace Tests\Feature;

use App\Jobs\{AnalyseInvoicePdfPart,DispatchInvoicePdfBatchAnalyses,ProcessInvoicePdfBatch};
use App\Models\{Company,Invoice,InvoicePdfBatch,InvoicePdfBatchImport,User};
use App\Services\{LocalInvoiceScanner,PdfInvoiceBatchImportService,PdfInvoiceBatchProcessor};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue,Storage};
use Tests\TestCase;

final class InvoicePdfBatchImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_parts_are_queued_once_and_appear_on_the_client_invoice_list(): void
    {
        $office = Company::create(['name'=>'Office','email'=>'batch-import@example.test','workspace_type'=>'accounting']);
        $client = $office->accountingClients()->create(['name'=>'Customer']);
        $other = $office->accountingClients()->create(['name'=>'Other customer']);
        $owner = User::factory()->create(['company_id'=>$office->id,'role'=>'owner']);
        $staff = User::factory()->create(['company_id'=>$office->id,'role'=>'member']);
        $batch = InvoicePdfBatch::create(['company_id'=>$office->id,'accounting_client_id'=>$client->id,
            'state'=>'ready','pages'=>3,'ranges'=>[[1,1],[2,2],[3,3]]]);
        Storage::fake('local');
        Queue::fake();
        config(['invoice-pdf-batches.enabled'=>true,'invoice-pdf-batches.bin_dir'=>'/usr/bin',
            'softone.demo_company_id'=>$office->id,'softone.unlimited_preview_upload_user_id'=>$owner->id]);
        $binDir = sys_get_temp_dir().'/invoice-batch-import-'.bin2hex(random_bytes(6));
        mkdir($binDir,0700);
        foreach (['pdfinfo','pdftotext','pdfseparate','pdfunite'] as $name) {
            file_put_contents($binDir.'/'.$name,"#!/bin/sh\nprintf 'Invoice Number: T-001\\fΙδιωτικό Συμφωνητικό\\fInvoice Number: T-003\\f'");
            chmod($binDir.'/'.$name,0700);
        }
        try {
            config(['invoice-pdf-batches.bin_dir'=>$binDir]);
            foreach ([1,2,3] as $part) Storage::disk('local')->put($batch->directory().'/output/'.$part.'.pdf','synthetic');
            $scanner = new class extends LocalInvoiceScanner {
                public int $calls = 0;
                public static function available(): bool { return true; }
                public function scan(string $path): array {
                    $this->calls++;
                    return ['invoice_number'=>'FIXTURE-'.$this->calls,'issuer'=>['name'=>'Synthetic Issuer','vat_number'=>'000000012'],
                        'totals'=>['subtotal'=>100,'vat_total'=>24,'grand_total'=>124]];
                }
            };
            $this->app->instance(LocalInvoiceScanner::class,$scanner);
            $url=route('accounting.clients.pdf-batches.analyse',[$client->id,$batch->id]);
            $show=route('accounting.clients.pdf-batches.show',[$client->id,$batch->id]);
            $this->actingAs($staff)->post($url,['parts'=>[1]])->assertForbidden();
            $this->actingAs($owner)->post(route('accounting.clients.pdf-batches.analyse',[$other->id,$batch->id]),['parts'=>[1]])->assertNotFound();
            $this->from($show)->post($url,['parts'=>[1,2]])->assertSessionHasErrors('parts');
            Queue::assertNothingPushed();
            $this->post($url,['parts'=>[1,3]])->assertRedirect($show);
            $this->post($url,['parts'=>[1,3]])->assertRedirect($show);
            Queue::assertPushed(AnalyseInvoicePdfPart::class,2);
            $this->assertDatabaseCount('invoices',0);
            $this->get(route('accounting.clients.pdf-batches.status',[$client->id,$batch->id]))->assertJsonPath('analysisPending',true);
            foreach (InvoicePdfBatchImport::all() as $import) {
                app(PdfInvoiceBatchImportService::class)->analyse($import->id);
                app(PdfInvoiceBatchImportService::class)->analyse($import->id);
            }
            $this->assertSame(2,$scanner->calls);
            $this->assertSame(2,Invoice::withoutGlobalScopes()->where('company_id',$office->id)->where('accounting_client_id',$client->id)->count());
            $this->assertDatabaseCount('invoices',2);
            $this->assertDatabaseMissing('invoice_pdf_batch_imports',['part'=>2]);
            $this->get(route('accounting.clients.pdf-batches.status',[$client->id,$batch->id]))->assertJsonPath('analysisPending',false);
            $this->get($show)->assertOk()->assertSee('Άνοιγμα λίστας τιμολογίων');
            $this->get(route('invoices.index',['client'=>$client->id]))->assertOk()->assertSee('FIXTURE-2');
        } finally {
            foreach (glob($binDir.'/*') ?: [] as $path) unlink($path);
            rmdir($binDir);
        }
    }

    public function test_failed_analysis_does_not_cancel_other_parts_and_failed_split_clears_the_waiting_state(): void
    {
        $office = Company::create(['name'=>'Office','email'=>'split-job@example.test','workspace_type'=>'accounting']);
        $client = $office->accountingClients()->create(['name'=>'Customer']);
        $owner = User::factory()->create(['company_id'=>$office->id,'role'=>'owner']);
        $batch = InvoicePdfBatch::create(['company_id'=>$office->id,'accounting_client_id'=>$client->id,
            'state'=>'ready','pages'=>3,'ranges'=>[[1,1],[2,2],[3,3]]]);
        $make = fn ($part) => InvoicePdfBatchImport::create([
            'batch_id'=>$batch->id, 'requested_by'=>$owner->id, 'part'=>$part, 'state'=>'queued',
        ]);
        $first = $make(1);
        $second = $make(2);
        Queue::fake();
        (new DispatchInvoicePdfBatchAnalyses($batch->id))->handle();
        Queue::assertPushed(AnalyseInvoicePdfPart::class,2);
        (new AnalyseInvoicePdfPart($first->id))->failed(null);
        $this->assertSame('failed',$first->fresh()->state);
        $this->assertSame('queued',$second->fresh()->state);

        $batch->update(['state'=>'splitting']);
        (new ProcessInvoicePdfBatch($batch->id,true))->failed(null);
        $this->assertSame('failed',$batch->fresh()->state);
        $this->assertSame('failed',$second->fresh()->state);
        $this->assertSame('split',$second->fresh()->reason);
    }
}
