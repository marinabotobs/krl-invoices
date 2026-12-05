<?php

namespace App\Services;

use App\Models\{AccountingClient,Company,Invoice,InvoicePdfBatch,InvoicePdfBatchImport,User};
use Illuminate\Support\Facades\{DB,Storage};
use RuntimeException;
use Throwable;

final class PdfInvoiceBatchImportService
{
    public function analyse(int $id): void
    {
        if (! InvoicePdfBatchImport::whereKey($id)->where('state','queued')->update(['state'=>'scanning'])) return;
        $import = InvoicePdfBatchImport::findOrFail($id);
        $batch = InvoicePdfBatch::find($import->batch_id);
        $user = User::find($import->requested_by);
        $company = $batch ? Company::find($batch->company_id) : null;
        $path = $trial = $reservation = null;
        $trialTaken = false;
        $reason = 'processing';
        try {
            if (!$batch || $batch->state !== 'ready' || !$user || !$user->isAdmin() || !$company?->isAccountingOffice()
                || (int)$user->company_id !== (int)$company->id || !PdfInvoiceBatchProcessor::available((int)$company->id)
                || !AccountingClient::where('company_id',$company->id)->whereKey($batch->accounting_client_id)->exists()) {
                throw new RuntimeException('Scope');
            }
            $range = $batch->ranges[$import->part - 1] ?? null;
            $disk = Storage::disk(Invoice::FILE_DISK);
            $source = $batch->directory().'/output/'.$import->part.'.pdf';
            if (!$range || $range[1]-$range[0]+1>8 || !$disk->exists($source) || $disk->size($source)>10*1024*1024) {
                $reason = 'size';
                throw new RuntimeException('Unsupported input');
            }
            $useClaude = PdfInvoiceBatchAnalysisPolicy::usesClaude((int)$company->id);
            if (!PdfInvoiceBatchAnalysisPolicy::canAnalyse((int)$company->id)) {
                $reason = 'unavailable';
                throw new RuntimeException('Invoice analyser not available');
            }
            $unlimited = SoftoneGateway::unlimitedPreviewUploads($user,(int)$company->id) || $user->is_super_admin;
            if (!$unlimited) {
                $reason = 'quota';
                $trial = $company->governingTrial();
                if ($trial) {
                    if (!$trial->reserveSlot()) throw new RuntimeException('Trial unavailable');
                    $trialTaken = true;
                } elseif ($company->hasManualInvoiceContract()) {
                    $reservation = $company->reserveManualInvoiceSlot();
                    if (!$reservation) throw new RuntimeException('Contract unavailable');
                } elseif (!$company->canCreateInvoice()) {
                    throw new RuntimeException('Quota unavailable');
                }
            }

            $reason = 'processing';
            $path = 'invoices/'.bin2hex(random_bytes(24)).'.pdf';
            if (!$disk->copy($source,$path)) throw new RuntimeException('Copy failed');
            $data = $useClaude
                ? app(ClaudeInvoiceExtractor::class)->extractBatchInvoice($path,Invoice::FILE_DISK)
                : app(LocalInvoiceScanner::class)->scan($path);
            if ($useClaude && (blank($data['invoice_number'] ?? null) || blank($data['issuer']['name'] ?? null))) {
                $reason = 'not_invoice';
                throw new RuntimeException('Invoice identity unavailable');
            }
            if ($useClaude) {
                // Don't retain the model response in batch imports; the parsed fields suffice for review.
                unset($data['raw_response']);
            }
            $metadata = LocalInvoiceScanner::metadata($data['raw_response'] ?? null);
            if (!empty($metadata['order_confirmation']) || (!$import->known_invoice && (
                empty($data['invoice_number']) || empty($data['issuer']['vat_number'])))) {
                $reason = 'not_invoice';
                throw new RuntimeException('Could not confirm document type');
            }

            DB::transaction(function () use ($batch,$company,$user,$import,$data,$path,$unlimited,$trialTaken,$reservation): void {
                $invoice = InvoiceUploadWriter::persist($data,$path,'PDF-'.substr($batch->id,0,8).'-'.$import->part.'.pdf',
                    $user->id,$company->id,$batch->accounting_client_id);
                if (!$unlimited && !$trialTaken && !$reservation) $company->incrementInvoiceUsage();
                $import->update(['state'=>'complete','invoice_id'=>$invoice->id,'reason'=>null]);
            });
        } catch (Throwable) {
            if ($trialTaken) $trial->releaseSlot();
            if ($reservation) $company->releaseManualInvoiceSlot($reservation);
            if ($path) Storage::disk(Invoice::FILE_DISK)->delete($path);
            $import->update(['state'=>'failed','reason'=>$reason]);
        }
    }
}
