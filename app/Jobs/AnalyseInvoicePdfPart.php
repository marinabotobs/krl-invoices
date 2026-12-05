<?php

namespace App\Jobs;

use App\Models\InvoicePdfBatchImport;
use App\Services\PdfInvoiceBatchImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class AnalyseInvoicePdfPart implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 180;
    public bool $failOnTimeout = true;

    public function __construct(public int $importId)
    {
        $this->onConnection('invoice_pdf_batches');
    }

    public function handle(PdfInvoiceBatchImportService $service): void
    {
        $service->analyse($this->importId);
    }

    public function failed(?Throwable $error): void
    {
        InvoicePdfBatchImport::whereKey($this->importId)->whereIn('state', ['queued','scanning'])
            ->update(['state'=>'failed','reason'=>'processing']);
    }
}
