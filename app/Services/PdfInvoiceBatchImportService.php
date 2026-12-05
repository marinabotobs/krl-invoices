<?php

namespace App\Services;

use App\Models\{AccountingClient,Company,Invoice,InvoicePdfBatch,InvoicePdfBatchImport,InvoiceUsage,TrialEntitlement,User};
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
            $reason = 'quota';
            $path = 'invoices/'.bin2hex(random_bytes(24)).'.pdf';
            DB::transaction(function () use ($company,$import,$path,$unlimited): void {
                $active = InvoicePdfBatchImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
                if ($active->state !== 'scanning') throw new RuntimeException('Run is no longer active');
                $kind = $id = null;
                if (!$unlimited) {
                    $trial = $company->governingTrial();
                    if ($trial) {
                        if (!$trial->reserveSlot()) throw new RuntimeException('Trial unavailable');
                        $kind = 'trial'; $id = $trial->id;
                    } elseif ($company->hasManualInvoiceContract()) {
                        $reservation = $company->reserveManualInvoiceSlot();
                        if (!$reservation) throw new RuntimeException('Contract unavailable');
                        $kind = 'monthly'; $id = $reservation->id;
                    } elseif ($company->hasInvoiceEntitlement() && $company->invoiceLimit() > 0) {
                        $usage = InvoiceUsage::getCurrentMonthUsage($company->id);
                        if (InvoiceUsage::whereKey($usage->id)->where('count','<',$company->invoiceLimit())->increment('count') !== 1) {
                            throw new RuntimeException('Quota unavailable');
                        }
                        $kind = 'monthly'; $id = $usage->id;
                    } else {
                        throw new RuntimeException('Quota unavailable');
                    }
                }
                $active->update(['reservation_kind'=>$kind,'reservation_id'=>$id,'working_path'=>$path]);
            });
            $reason = 'processing';
            if (!$disk->copy($source,$path)) throw new RuntimeException('Copy failed');
            $data = $useClaude
                ? app(PdfInvoiceBatchClaude::class)->extract($path)
                : app(LocalInvoiceScanner::class)->scan($path);
            if ($useClaude && (blank($data['invoice_number'] ?? null) || blank($data['issuer']['name'] ?? null))) {
                $reason = 'not_invoice';
                throw new RuntimeException('Invoice identity unavailable');
            }
            if ($useClaude) {
                // Don't retain the model response in batch imports; the parsed fields suffice for review.
                $data['raw_response'] = is_numeric($data['payable'] ?? null)
                    ? json_encode(['batch_payable'=>(float)$data['payable']],JSON_THROW_ON_ERROR) : null;
            }
            $metadata = LocalInvoiceScanner::metadata($data['raw_response'] ?? null);
            if (!empty($metadata['order_confirmation']) || (!$import->known_invoice && (
                empty($data['invoice_number']) || empty($data['issuer']['vat_number'])))) {
                $reason = 'not_invoice';
                throw new RuntimeException('Could not confirm document type');
            }

            DB::transaction(function () use ($batch,$company,$user,$import,$data,$path): void {
                $active = InvoicePdfBatchImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
                if ($active->state !== 'scanning' || $active->working_path !== $path) throw new RuntimeException('Run is no longer active');
                $invoice = InvoiceUploadWriter::persist($data,$path,'PDF-'.substr($batch->id,0,8).'-'.$import->part.'.pdf',
                    $user->id,$company->id,$batch->accounting_client_id);
                $active->update(['state'=>'complete','invoice_id'=>$invoice->id,'reason'=>null,
                    'reservation_kind'=>null,'reservation_id'=>null,'working_path'=>null]);
            });
        } catch (Throwable) {
            self::fail($import->id,$reason);
        }
    }

    public static function fail(int $id, string $reason = 'processing'): void
    {
        $path = DB::transaction(function () use ($id,$reason): ?string {
            $record = InvoicePdfBatchImport::whereKey($id)->lockForUpdate()->first();
            if (!$record || !in_array($record->state,['queued','scanning'],true)) return null;
            if ($record->reservation_kind === 'trial') TrialEntitlement::find($record->reservation_id)?->releaseSlot();
            if ($record->reservation_kind === 'monthly') {
                InvoiceUsage::whereKey($record->reservation_id)->where('count','>',0)->decrement('count');
            }
            $path = $record->working_path;
            $record->update(['state'=>'failed','reason'=>$reason,'reservation_kind'=>null,
                'reservation_id'=>null,'working_path'=>null]);
            return $path;
        });
        if (is_string($path) && preg_match('/\Ainvoices\/[a-f0-9]{48}\.pdf\z/D',$path)) Storage::disk(Invoice::FILE_DISK)->delete($path);
    }
}
