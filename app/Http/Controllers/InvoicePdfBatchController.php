<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessInvoicePdfBatch;
use App\Models\AccountingClient;
use App\Models\Company;
use App\Models\InvoicePdfBatch;
use App\Services\PdfInvoiceBatchProcessor;
use App\Services\PdfInvoiceBoundaries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class InvoicePdfBatchController
{
    private function client(Request $request, string $id): AccountingClient
    {
        $user = $request->user();
        $company = $user->company;
        abort_unless($company?->isAccountingOffice() && PdfInvoiceBatchProcessor::available((int) $company->id), 404);
        abort_unless($user->isAdmin(), 403);

        return $company->accountingClients()->findOrFail($id);
    }

    private function batch(AccountingClient $client, string $id): InvoicePdfBatch
    {
        return InvoicePdfBatch::where('company_id', $client->company_id)
            ->where('accounting_client_id', $client->id)->findOrFail($id);
    }

    public function index(Request $request, string $client)
    {
        $selected = $this->client($request, $client);
        $batches = InvoicePdfBatch::where('company_id', $selected->company_id)
            ->where('accounting_client_id', $selected->id)->latest()->limit(8)->get();

        return response()->view('workspace.pdf-batch', ['client' => $selected, 'batches' => $batches, 'batch' => null])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $client)
    {
        $selected = $this->client($request, $client);
        $request->validate(['pdf' => 'required|file|mimes:pdf|max:40960'], [
            'pdf.required' => 'Διάλεξε ένα αρχείο PDF.',
            'pdf.mimes' => 'Χρειάζεται έγκυρο αρχείο PDF.',
            'pdf.max' => 'Το PDF πρέπει να είναι έως 40 MB.',
        ]);

        $disk = Storage::disk('local');
        $stored = null;
        try {
            $batch = DB::transaction(function () use ($selected, $request, $disk, &$stored) {
                Company::whereKey($selected->company_id)->lockForUpdate()->firstOrFail();
                $current = InvoicePdfBatch::where('company_id', $selected->company_id);
                if ((clone $current)->whereIn('state', ['queued','scanning','split_queued','splitting'])->exists()
                    || $current->count() >= 5) {
                    return null;
                }
                $batch = InvoicePdfBatch::create([
                    'company_id' => $selected->company_id, 'accounting_client_id' => $selected->id, 'state' => 'queued',
                ]);
                $stored = $batch->directory();
                if ($disk->putFileAs($stored, $request->file('pdf'), 'source.pdf') === false) {
                    throw new \RuntimeException('Private storage failed.');
                }
                ProcessInvoicePdfBatch::dispatch($batch->id);

                return $batch;
            });
        } catch (Throwable) {
            if ($stored !== null) $disk->deleteDirectory($stored);

            return back()->with('error', 'Το αρχείο δεν μπήκε στην ουρά χωρισμού.');
        }
        if ($batch === null) {
            return back()->with('error', 'Υπάρχει ενεργή εργασία ή το όριο των 5 παρτίδων έχει καλυφθεί. Περίμενε ή αφαίρεσε παλιά παρτίδα.');
        }

        return redirect()->route('accounting.clients.pdf-batches.show', [$selected->id, $batch->id]);
    }

    public function show(Request $request, string $client, string $batch)
    {
        $selected = $this->client($request, $client);
        return response()->view('workspace.pdf-batch', [
            'client' => $selected, 'batch' => $this->batch($selected, $batch), 'batches' => [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, string $client, string $batch)
    {
        $batch = $this->batch($this->client($request, $client), $batch);

        return response()->json(['state' => $batch->state, 'pages' => $batch->pages, 'processed' => $batch->processed_pages])
            ->header('Cache-Control', 'private, no-store');
    }

    public function confirm(Request $request, string $client, string $batch)
    {
        $selected = $this->client($request, $client);
        $batch = $this->batch($selected, $batch);
        abort_unless($batch->state === 'review', 409);
        $fields = $request->validate(['ranges' => 'required|string|max:2000', 'confirm_ranges' => 'accepted']);
        $ranges = PdfInvoiceBoundaries::parseRanges($fields['ranges'], $batch->pages);
        if ($ranges === null) {
            return back()->withInput()->withErrors(['ranges' => 'Κάλυψε όλες τις σελίδες μία φορά, με τη σειρά. Π.χ. 1–3, 4, 5–6.']);
        }

        DB::transaction(function () use ($selected, $batch, $ranges): void {
            Company::whereKey($selected->company_id)->lockForUpdate()->firstOrFail();
            abort_if(InvoicePdfBatch::where('company_id', $selected->company_id)
                ->whereIn('state', ['queued','scanning','split_queued','splitting'])->exists(), 409);
            abort_unless(InvoicePdfBatch::whereKey($batch->id)->where('state', 'review')->update([
                'ranges' => json_encode($ranges, JSON_THROW_ON_ERROR), 'state' => 'split_queued',
            ]) === 1, 409);
            ProcessInvoicePdfBatch::dispatch($batch->id, true);
        });

        return redirect()->route('accounting.clients.pdf-batches.show', [$selected->id, $batch->id]);
    }

    public function download(Request $request, string $client, string $batch, ?string $part = null)
    {
        $batch = $this->batch($this->client($request, $client), $batch);
        $disk = Storage::disk('local');
        $name = 'source.pdf';
        if ($part !== null) {
            abort_unless($batch->state === 'ready' && ctype_digit($part)
                && isset($batch->ranges[(int) $part - 1]), 404);
            $name = 'output/'.(int) $part.'.pdf';
        }
        $path = $batch->directory().'/'.$name;
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $part === null ? 'original-batch.pdf' : 'invoice-'.$part.'.pdf', [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $client, string $batch)
    {
        $selected = $this->client($request, $client);
        $request->validate(['delete_pdf_batch' => 'accepted']);
        $model = $this->batch($selected, $batch);
        $removed = InvoicePdfBatch::whereKey($model->id)->whereIn('state', ['review','ready','failed'])->delete();
        abort_unless($removed === 1, 409);
        Storage::disk('local')->deleteDirectory($model->directory());

        return redirect()->route('accounting.clients.pdf-batches.index', [$selected->id])->with('success', 'Η παρτίδα PDF αφαιρέθηκε.');
    }
}
