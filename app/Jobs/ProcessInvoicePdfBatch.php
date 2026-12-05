<?php

namespace App\Jobs;

use App\Models\{InvoicePdfBatch,InvoicePdfBatchImport};
use App\Services\PdfInvoiceBatchProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessInvoicePdfBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 1200;
    public bool $failOnTimeout = true;

    public function __construct(public string $batchId, public bool $split = false)
    {
        $this->onConnection('invoice_pdf_batches');
    }

    public function handle(PdfInvoiceBatchProcessor $processor): void
    {
        $batch = InvoicePdfBatch::find($this->batchId);
        if (! $batch || ! PdfInvoiceBatchProcessor::available((int) $batch->company_id)) {
            $batch?->update(['state' => 'failed']);
            return;
        }
        $next = $this->split ? 'splitting' : 'scanning';
        $expected = $this->split ? 'split_queued' : 'queued';
        if (! InvoicePdfBatch::whereKey($batch->id)->where('state', $expected)->update(['state' => $next])) return;

        try {
            $this->split ? $processor->split($batch) : $processor->detect($batch);
        } catch (Throwable) {
            // Do not log paths, invoice text or contents of stderr.
            $batch->update(['state' => 'failed']);
        }
    }

    public function failed(?Throwable $error): void
    {
        InvoicePdfBatch::whereKey($this->batchId)->whereIn('state', ['queued','scanning','split_queued','splitting'])->update(['state' => 'failed']);
        if ($this->split && \Illuminate\Support\Facades\Schema::hasTable('invoice_pdf_batch_imports')) {
            InvoicePdfBatchImport::where('batch_id',$this->batchId)->where('state','queued')
                ->update(['state'=>'failed','reason'=>'split']);
        }
    }
}
