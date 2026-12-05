<?php

namespace App\Jobs;

use App\Models\{InvoicePdfBatch,InvoicePdfBatchImport};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DispatchInvoicePdfBatchAnalyses implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $batchId)
    {
        $this->onConnection('invoice_pdf_batches');
    }

    public function handle(): void
    {
        DB::transaction(function (): void {
            $batch = InvoicePdfBatch::whereKey($this->batchId)->lockForUpdate()->first();
            if ($batch?->state !== 'ready') {
                $this->markQueuedImportsFailed('split');
                return;
            }

            // Give each part its own job so a failed part never blocks its siblings.
            // Queue records and import state share the existing database connection.
            foreach (InvoicePdfBatchImport::where('batch_id', $batch->id)->where('state','queued')->orderBy('part')->pluck('id') as $id) {
                AnalyseInvoicePdfPart::dispatch($id)->beforeCommit();
            }
        });
    }

    public function failed(?Throwable $error): void
    {
        $this->markQueuedImportsFailed('processing');
    }

    private function markQueuedImportsFailed(string $reason): void
    {
        InvoicePdfBatchImport::where('batch_id',$this->batchId)->where('state','queued')
            ->update(['state'=>'failed','reason'=>$reason]);
    }
}
