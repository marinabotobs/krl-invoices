<?php

namespace App\Http\Controllers;

use App\Jobs\{AnalyseInvoicePdfPart,DispatchInvoicePdfBatchAnalyses,ProcessInvoicePdfBatch};
use App\Models\AccountingClient;
use App\Models\Company;
use App\Models\{InvoicePdfBatch,InvoicePdfBatchImport};
use App\Services\{PdfInvoiceBatchAnalysisPolicy,PdfInvoiceBatchHaikuProposal,PdfInvoiceBatchProcessor};
use App\Services\PdfInvoiceBoundaries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Bus,DB};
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

    public function show(Request $request, string $client, string $batch, PdfInvoiceBatchProcessor $processor)
    {
        $selected = $this->client($request, $client);
        $record = $this->batch($selected, $batch);

        return response()->view('workspace.pdf-batch', [
            'client' => $selected, 'batch' => $record, 'batches' => [],
            'suggestion' => $processor->improveWeakTextProposal($record),
            'imports' => $record->state === 'ready'
                ? InvoicePdfBatchImport::where('batch_id',$record->id)->get()->keyBy('part') : collect(),
            'importKinds' => $processor->importKinds($record),

        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, string $client, string $batch)
    {
        $batch = $this->batch($this->client($request, $client), $batch);

        return response()->json(['state' => $batch->state, 'pages' => $batch->pages, 'processed' => $batch->processed_pages,
            'analysisPending' => $batch->state === 'ready' && InvoicePdfBatchImport::where('batch_id',$batch->id)
                ->whereIn('state',['queued','scanning'])->exists()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function previewPage(Request $request, string $client, string $batch, string $page, PdfInvoiceBatchProcessor $processor)
    {
        $batch = $this->batch($this->client($request, $client), $batch);
        $page = (int) $page;
        abort_unless($batch->state === 'review' && $page >= 1 && $page <= $batch->pages
            && $processor::canPreviewPage(), 404);

        try {
            $png = $processor->previewPage($batch, $page);
        } catch (Throwable) {
            abort(422, 'Η σελίδα δεν μπορεί να εμφανιστεί. Άνοιξε το πρωτότυπο PDF.');
        }
        abort_unless(str_starts_with($png, "\x89PNG\r\n\x1a\n") && strlen($png) < 8 * 1024 * 1024, 422);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function suggest(Request $request, string $client, string $batch, PdfInvoiceBatchHaikuProposal $analyser)
    {
        $selected = $this->client($request,$client);
        $record = $this->batch($selected,$batch);
        abort_unless(PdfInvoiceBatchHaikuProposal::available($record),404);
        $request->validate(['send_to_claude'=>'accepted']);
        try {
            $plan = $analyser->propose($record);
            DB::transaction(function () use ($record,$plan): void {
                $active = InvoicePdfBatch::whereKey($record->id)->lockForUpdate()->firstOrFail();
                abort_unless($active->state === 'review',409);
                Storage::disk('local')->put($active->directory().'/claude-groups.json',json_encode($plan,JSON_THROW_ON_ERROR));
                $active->update(['ranges'=>array_map(fn ($entry)=>[$entry[0],$entry[1]],$plan), 'review_pages'=>[]]);
            });
        } catch (Throwable) {
            return back()->with('error','Δεν δημιουργήθηκε πρόταση Claude. Μπορείς να ελέγξεις ή να χωρίσεις το αρχείο χειροκίνητα.');
        }

        return redirect()->route('accounting.clients.pdf-batches.show',[$selected->id,$record->id])
            ->with('success','Η πρόταση του Claude είναι έτοιμη. Έλεγξε τις ομάδες πριν επιβεβαιώσεις.');
    }

    public function confirm(Request $request, string $client, string $batch, PdfInvoiceBatchProcessor $processor)
    {
        $selected = $this->client($request, $client);
        $batch = $this->batch($selected, $batch);
        abort_unless($batch->state === 'review', 409);
        $fields = $request->validate(['ranges' => 'required|string|max:2000', 'confirm_ranges' => 'accepted', 'analyse_after_split' => 'sometimes|accepted']);
        $ranges = PdfInvoiceBoundaries::parseRanges($fields['ranges'], $batch->pages);
        if ($ranges === null) {
            return back()->withInput()->withErrors(['ranges' => 'Κάλυψε όλες τις σελίδες μία φορά, με τη σειρά. Π.χ. 1–3, 4, 5–6.']);
        }

        $automaticParts = [];
        if (isset($fields['analyse_after_split'])) {
            abort_unless(PdfInvoiceBatchAnalysisPolicy::canAnalyse((int)$selected->company_id),409);
            foreach ($processor->classifyRanges($batch,$ranges) as $index => $kind) {
                if ($kind === 'invoice' && $ranges[$index][1]-$ranges[$index][0]+1 <= 8) $automaticParts[] = $index+1;
            }
        }

        DB::transaction(function () use ($selected, $batch, $ranges, $automaticParts, $request): void {
            Company::whereKey($selected->company_id)->lockForUpdate()->firstOrFail();
            abort_if(InvoicePdfBatch::where('company_id', $selected->company_id)
                ->whereIn('state', ['queued','scanning','split_queued','splitting'])->exists(), 409);
            abort_unless(InvoicePdfBatch::whereKey($batch->id)->where('state', 'review')->update([
                'ranges' => json_encode($ranges, JSON_THROW_ON_ERROR), 'state' => 'split_queued',
            ]) === 1, 409);
            if ($automaticParts === []) {
                ProcessInvoicePdfBatch::dispatch($batch->id, true);
            } else {
                foreach ($automaticParts as $part) {
                    InvoicePdfBatchImport::create(['batch_id'=>$batch->id,'part'=>$part,
                        'requested_by'=>$request->user()->id,'state'=>'queued','known_invoice'=>true]);
                }
                Bus::chain([new ProcessInvoicePdfBatch($batch->id,true), new DispatchInvoicePdfBatchAnalyses($batch->id)])
                    ->onConnection('invoice_pdf_batches')->onQueue('invoice-pdf-batches')->dispatch();
            }
        });

        return redirect()->route('accounting.clients.pdf-batches.show', [$selected->id, $batch->id]);
    }

    public function analyse(Request $request, string $client, string $batch, PdfInvoiceBatchProcessor $processor)
    {
        $selected = $this->client($request,$client);
        $record = $this->batch($selected,$batch);
        abort_unless($record->state === 'ready' && PdfInvoiceBatchAnalysisPolicy::canAnalyse((int)$selected->company_id),409);
        $fields = $request->validate(['parts'=>'required|array|min:1|max:200','parts.*'=>'required|integer|min:1|max:200|distinct']);
        $parts = array_map('intval',$fields['parts']);
        $kinds = $processor->importKinds($record);
        $disk = Storage::disk('local');
        foreach ($parts as $part) {
            $range = $record->ranges[$part-1] ?? null;
            $kind = $kinds[$part-1] ?? 'unknown';
            $source = $record->directory().'/output/'.$part.'.pdf';
            if (!$range || $kind === 'agreement' || $range[1]-$range[0]+1>8 || !$disk->exists($source)
                || $disk->size($source)>10*1024*1024) {
                return back()->withErrors(['parts'=>'Κάποιο επιλεγμένο αρχείο δεν είναι κατάλληλο για ανάλυση τιμολογίου.']);
            }
        }
        DB::transaction(function () use ($record,$selected,$parts,$kinds,$request): void {
            Company::whereKey($selected->company_id)->lockForUpdate()->firstOrFail();
            abort_unless(InvoicePdfBatch::whereKey($record->id)->where('state','ready')->lockForUpdate()->first(),409);
            foreach ($parts as $part) {
                $entry = InvoicePdfBatchImport::firstOrCreate(['batch_id'=>$record->id,'part'=>$part],[
                    'requested_by'=>$request->user()->id,'state'=>'queued','known_invoice'=>($kinds[$part-1]??null)==='invoice',
                ]);
                if ($entry->wasRecentlyCreated) AnalyseInvoicePdfPart::dispatch($entry->id)->beforeCommit();
            }
        });
        return redirect()->route('accounting.clients.pdf-batches.show',[$selected->id,$record->id]);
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
        $removed = DB::transaction(function () use ($selected,$model) {
            Company::whereKey($selected->company_id)->lockForUpdate()->firstOrFail();
            abort_if(InvoicePdfBatchImport::where('batch_id',$model->id)->whereIn('state',['queued','scanning'])->exists(),409);
            return InvoicePdfBatch::whereKey($model->id)->whereIn('state', ['review','ready','failed'])->delete();
        });
        abort_unless($removed === 1, 409);
        Storage::disk('local')->deleteDirectory($model->directory());

        return redirect()->route('accounting.clients.pdf-batches.index', [$selected->id])->with('success', 'Η παρτίδα PDF αφαιρέθηκε.');
    }
}
