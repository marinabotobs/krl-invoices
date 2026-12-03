<?php

namespace Tests\Feature;

use App\Jobs\ProcessInvoicePdfBatch;
use App\Models\Company;
use App\Models\InvoicePdfBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvoicePdfBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_routes_check_company_and_owner_and_confirm_only_a_complete_partition(): void
    {
        $office = Company::create(['name' => 'Fixture Office', 'email' => 'pdf-office@example.test', 'workspace_type' => 'accounting']);
        $client = $office->accountingClients()->create(['name' => 'Fixture client']);
        $other = $office->accountingClients()->create(['name' => 'Other client']);
        $owner = User::factory()->create(['company_id' => $office->id, 'role' => 'owner']);
        $member = User::factory()->create(['company_id' => $office->id, 'role' => 'member']);
        $batch = InvoicePdfBatch::create(['company_id'=>$office->id, 'accounting_client_id'=>$client->id, 'state'=>'review',
            'pages'=>5, 'ranges'=>[[1,2],[3,5]], 'review_pages'=>[]]);
        // Role and routing tests do not need a PDF parser or a real system command.
        $binDir = sys_get_temp_dir().'/invoice-pdf-test-'.bin2hex(random_bytes(6));
        mkdir($binDir, 0700);
        foreach (['pdfinfo','pdftotext','pdfseparate','pdfunite'] as $name) {
            touch($binDir.'/'.$name);
            chmod($binDir.'/'.$name, 0700);
        }
        try {
            config(['invoice-pdf-batches.enabled'=>true,'invoice-pdf-batches.bin_dir'=>$binDir,'softone.demo_company_id'=>$office->id]);
            Storage::fake('local');
            Queue::fake();
            $url = route('accounting.clients.pdf-batches.show', [$client->id, $batch->id]);
            $this->actingAs($member)->get($url)->assertForbidden();
            $this->actingAs($owner)->get(route('accounting.clients.pdf-batches.show', [$other->id, $batch->id]))->assertNotFound();
            $this->get(route('accounting.clients.pdf-batches.download', [$client->id, $batch->id, 1]))->assertNotFound();
            $confirm = route('accounting.clients.pdf-batches.confirm', [$client->id, $batch->id]);
            $this->from($url)->post($confirm,['ranges'=>'1-2,4-5','confirm_ranges'=>1])->assertSessionHasErrors('ranges');
            Queue::assertNothingPushed();
            $this->post($confirm,['ranges'=>'1–2,3–5','confirm_ranges'=>1])->assertRedirect($url);
            Queue::assertPushed(ProcessInvoicePdfBatch::class, fn ($job) => $job->split && $job->batchId === $batch->id);
            $this->post($confirm,['ranges'=>'1–2,3–5','confirm_ranges'=>1])->assertConflict();
        } finally {
            foreach (glob($binDir.'/*') ?: [] as $p) unlink($p);
            rmdir($binDir);
        }
    }
}
