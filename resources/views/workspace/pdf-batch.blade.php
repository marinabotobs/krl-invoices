@extends('workspace.layout')
@section('title', 'Διαχωρισμός ενιαίου PDF')
@section('workspace')
    <header class="iai-work-head">
        <div><h1>Διαχωρισμός ενιαίου PDF</h1><p>Πελάτης: <strong>{{ $client->name }}</strong></p></div>
        <a class="iai-work-secondary" href="{{ route('invoices.create', ['client' => $client->id]) }}">Ανέβασμα μεμονωμένων αρχείων</a>
    </header>
    @if(!$batch)
        <section class="iai-work-panel">
            <h2>Ένα PDF, πολλά παραστατικά</h2>
            <p>Το InvoiceAI αναζητά αριθμούς παραστατικών και ενδείξεις σελίδων. Μόλις ολοκληρωθεί, μπορείς να ελέγξεις και να διορθώσεις τις προτεινόμενες ομάδες πριν χωριστεί το αρχείο.</p>
            <form method="post" action="{{ route('accounting.clients.pdf-batches.store', $client->id) }}" enctype="multipart/form-data" class="iai-erp-form">
                @csrf
                <label>Ενιαίο αρχείο PDF (έως 40 MB και 200 σελίδες)
                    <input type="file" name="pdf" accept="application/pdf,.pdf" required>
                </label>
                @error('pdf') <p role="alert">{{ $message }}</p> @enderror
                <button class="iai-work-primary" type="submit">Εντοπισμός παραστατικών</button>
            </form>
            @if($batches->isNotEmpty())
                <h3>Πρόσφατες παρτίδες</h3>
                <ul>
                    @foreach($batches as $item)
                        <li><a href="{{ route('accounting.clients.pdf-batches.show', [$client->id,$item->id]) }}">Παρτίδα {{ date_el($item->created_at, true) }}</a>
                            @if($item->pages) · {{ $item->pages }} σελίδες @endif</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @else
        @php
            $pending = in_array($batch->state,['queued','scanning','split_queued','splitting'],true);
            $stageUrl = route('accounting.clients.pdf-batches.status', [$client->id,$batch->id]);
            $proposed = $suggestion['ranges'] ?? $batch->ranges ?? [];
            $flags = $suggestion['review'] ?? $batch->review_pages ?? [];
            $ranges = collect($proposed)->map(fn($pair) => $pair[0] === $pair[1] ? $pair[0] : $pair[0].'–'.$pair[1])->implode(', ');
        @endphp
        <p><a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.index', [$client->id]) }}">Όλες οι παρτίδες αυτού του πελάτη</a></p>
        <section class="iai-work-panel" style="margin-top:12px">
            @if($pending)
                <h2>Εργασία στο παρασκήνιο</h2>
                <p data-pdf-progress role="status">{{ $batch->state === 'scanning' ? 'Εντοπισμός ορίων σελίδας' : 'Σε ουρά ή σε επεξεργασία' }}.</p>
                <p>Μπορείς να φύγεις από τη σελίδα και να επιστρέψεις από τις πρόσφατες παρτίδες.</p>
                <noscript><a href="{{ url()->current() }}">Ανανέωση κατάστασης</a></noscript>
            @elseif($batch->state === 'review')
                <link rel="stylesheet" href="{{ asset('css/invoiceai-pdf-review.css').'?v=4' }}">
                <h2>Πώς θα χωριστεί το PDF;</h2>
                <p>Το αρχείο έχει {{ $batch->pages }} σελίδες. Άνοιξε ένα έγγραφο ή μια σελίδα για έλεγχο. Αν βλέπεις την αρχή νέου εγγράφου, πάτησε «Νέο έγγραφο εδώ».</p>
                @if($flags)
                    <p class="iai-pdf-warning"><strong>Οι προτάσεις δεν είναι βέβαιες.</strong> Έλεγξε τις επισημασμένες σελίδες πριν συνεχίσεις.</p>
                @endif
                @if(\App\Services\PdfInvoiceBatchHaikuProposal::available($batch))
                    <details>
                        <summary>Πρόταση διαχωρισμού με Claude</summary>
                        <p>Για αυτή την προαιρετική πρόταση, αποστέλλεται στην Anthropic ολόκληρο το αρχικό PDF, μαζί με τυχόν μη τιμολογιακά έγγραφα. Μπορείς αντί γι’ αυτό να διορθώσεις τις σελίδες χειροκίνητα.</p>
                        <form method="post" action="{{ route('accounting.clients.pdf-batches.suggest',[$client->id,$batch->id]) }}">
                            @csrf
                            <button class="iai-work-secondary" type="submit" name="send_to_claude" value="1">Αποστολή PDF στο Claude για πρόταση</button>
                        </form>
                    </details>
                @endif
                <div class="iai-pdf-review" data-pdf-review data-pages="{{ $batch->pages }}" data-review="{{ json_encode($flags ?? []) }}">
                    <section id="pdf-review-viewer" class="iai-pdf-viewer" aria-label="Προεπισκόπηση πρωτοτύπου">
                        <div class="iai-pdf-viewer-bar">
                            <strong>Πρωτότυπο PDF</strong>
                            <a class="iai-pdf-mobile-jump" href="#pdf-review-controls">Έγγραφα ↓</a>
                            <a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id]) }}">Λήψη πρωτοτύπου</a>
                        </div>
                        @if(\App\Services\PdfInvoiceBatchProcessor::canPreviewPage())
                            <div class="iai-pdf-page-picker" data-pdf-page-picker hidden>
                                <h3 id="pdf-review-page-picker">Σελίδες του αρχικού PDF <span>({{ $batch->pages }})</span></h3>
                                <div class="iai-pdf-strip" data-pdf-strip aria-labelledby="pdf-review-page-picker" role="group"></div>
                            </div>
                            <div class="iai-pdf-nav" data-pdf-navigation hidden>
                                <button type="button" class="iai-work-secondary" data-pdf-step="-1" aria-label="Προηγούμενη σελίδα">←</button>
                                <label for="pdf-review-page">Σελίδα</label>
                                <input id="pdf-review-page" type="number" min="1" max="{{ $batch->pages }}" value="1" inputmode="numeric">
                                <span>/ {{ $batch->pages }}</span>
                                <button type="button" class="iai-work-secondary" data-pdf-step="1" aria-label="Επόμενη σελίδα">→</button>
                            </div>
                            <div class="iai-pdf-actions" data-pdf-actions hidden>
                                <button type="button" class="iai-work-primary" data-pdf-toggle></button>
                            </div>
                            <p class="iai-pdf-preview-label" data-pdf-preview-label role="status">Σελίδα 1 από {{ $batch->pages }}</p>
                            <p class="iai-pdf-scroll-hint" data-pdf-scroll-hint hidden></p>
                            <div id="pdf-review-image" class="iai-pdf-document-scroll" data-pdf-scroll tabindex="0"
                                aria-label="Σελίδες επιλεγμένου εγγράφου">
                                <img class="iai-pdf-page" data-pdf-image
                                    data-base="{{ route('accounting.clients.pdf-batches.preview-page', [$client->id,$batch->id,0]) }}"
                                    src="{{ route('accounting.clients.pdf-batches.preview-page', [$client->id,$batch->id,1]) }}"
                                    alt="Προεπισκόπηση σελίδας 1" decoding="async">
                            </div>
                        @else
                            <p>Για να ελέγξεις τις σελίδες, κατέβασε το πρωτότυπο.</p>
                        @endif
                    </section>
                    <form method="post" action="{{ route('accounting.clients.pdf-batches.confirm', [$client->id,$batch->id]) }}" class="iai-erp-form iai-pdf-controls" id="pdf-review-controls">
                        @csrf
                        <h3 data-pdf-count>{{ count($proposed) }} προτεινόμενα έγγραφα</h3>
                        <div class="iai-pdf-group-list" aria-label="Ομάδες σελίδων" data-pdf-groups hidden></div>
                        <button class="iai-work-secondary" type="button" data-pdf-reset hidden>Επαναφορά αρχικής πρότασης</button>
                        @if($flags)
                            <details><summary>Σελίδες προς έλεγχο</summary>
                                <div class="iai-pdf-flags">
                                    @foreach($flags as $flag)
                                        <button class="iai-work-secondary" type="button" data-pdf-jump="{{ $flag }}">Σελίδα {{ $flag }}</button>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                        <details open data-pdf-manual>
                            <summary>Χειροκίνητα όρια</summary>
                            <label for="pdf-review-ranges">Σελίδες ανά έγγραφο <small>Π.χ. 1, 2–5, 6.</small></label>
                            <textarea id="pdf-review-ranges" name="ranges" rows="2" maxlength="2000" required data-original="{{ $ranges }}" aria-describedby="pdf-review-status">{{ old('ranges',$ranges) }}</textarea>
                            @error('ranges') <p role="alert" data-pdf-input-error>{{ $message }}</p> @enderror
                        </details>
                        @error('confirm_ranges') <p role="alert">{{ $message }}</p> @enderror
                        <p id="pdf-review-status" role="status" aria-live="polite"></p>
                        @if(\App\Services\PdfInvoiceBatchAnalysisPolicy::canAnalyse((int)$client->company_id))
                            <input type="hidden" name="confirm_ranges" value="1">
                            <button class="iai-work-primary" type="submit" name="analyse_after_split" value="1">Επιβεβαίωση και ανάλυση τιμολογίων</button>
                            <button class="iai-work-secondary" type="submit">Μόνο διαχωρισμός</button>
                            <p><small>Η ανάλυση ξεκινά αυτόματα μετά τον διαχωρισμό για όσα αναγνωρίζονται ως τιμολόγια. Τα υπόλοιπα μένουν για επιλογή ή λήψη.</small></p>
                        @else
                            <button class="iai-work-primary" type="submit" name="confirm_ranges" value="1">Επιβεβαίωση και διαχωρισμός</button>
                        @endif
                        @if(\App\Services\PdfInvoiceBatchAnalysisPolicy::usesClaude((int)$client->company_id))
                            <p><small>Για την ανάλυση, τα αναγνωρισμένα τιμολόγια αποστέλλονται στην υπηρεσία Claude της Anthropic. Δεν στέλνεται το αρχικό ενιαίο PDF.</small></p>
                        @endif
                        <p><small>Για ψηφιακές υπογραφές, κράτησε το πρωτότυπο.</small></p>
                    </form>
                </div>
                <script defer src="{{ asset('js/invoiceai-pdf-review.js').'?v=5' }}"></script>
            @elseif($batch->state === 'ready')
                @php
                    $pendingAnalysis = $imports->contains(fn ($item) => in_array($item->state, ['queued','scanning'], true));
                    $localScanner = \App\Services\PdfInvoiceBatchAnalysisPolicy::canAnalyse((int)$client->company_id);
                    $completedCount = $imports->where('state','complete')->count();
                @endphp
                <h2>Ανάλυση τιμολογίων από το PDF</h2>
                <p>Ο διαχωρισμός έδωσε {{ count($batch->ranges) }} αρχεία. Επίλεξε ποια είναι τιμολόγια και θα αναλυθούν εδώ, χωρίς κατέβασμα ή νέο ανέβασμα.</p>
                @if($pendingAnalysis)
                    <p class="iai-pdf-warning" role="status">Η ανάλυση εκτελείται στο παρασκήνιο. Μπορείς να επιστρέψεις εδώ όταν τελειώσει.</p>
                @endif
                @if($completedCount)
                    <p role="status">Προστέθηκαν {{ $completedCount }} στη λίστα για έλεγχο.
                        <a class="iai-work-secondary" href="{{ route('invoices.index', ['client'=>$client->id]) }}">Άνοιγμα λίστας τιμολογίων</a>
                    </p>
                @endif
                @unless($localScanner)
                    <p class="iai-pdf-warning">Η ανάλυση δεν είναι διαθέσιμη. Μπορείς να κατεβάσεις τα χωριστά PDF.</p>
                @endunless
                <form method="post" action="{{ route('accounting.clients.pdf-batches.analyse', [$client->id,$batch->id]) }}" class="iai-erp-form iai-pdf-analysis">
                    @csrf
                    <fieldset>
                        <legend>Αρχεία για ανάλυση</legend>
                        <ol>
                            @foreach($batch->ranges as $pair)
                                @php
                                    $part = $loop->iteration;
                                    $entry = $imports->get($part);
                                    $kind = $importKinds[$part-1] ?? 'unknown';
                                    $eligible = $localScanner && !$entry && $kind !== 'agreement' && $pair[1]-$pair[0]+1 <= 8;
                                @endphp
                                <li>
                                    <label>
                                        @if($eligible)
                                            <input type="checkbox" name="parts[]" value="{{ $part }}" @checked($kind === 'invoice')>
                                        @endif
                                        <span>Έγγραφο {{ $part }} · {{ $pair[0] === $pair[1] ? 'Σελίδα '.$pair[0] : 'Σελίδες '.$pair[0].'–'.$pair[1] }}
                                            <small>
                                                @if($entry?->state === 'complete') Προστέθηκε στη λίστα τιμολογίων
                                                @elseif($entry?->state === 'failed') {{ match($entry->reason) {
                                                    'quota' => 'Δεν προστέθηκε: έλεγξε το διαθέσιμο όριο.',
                                                    'not_invoice' => 'Δεν επιβεβαιώθηκε ως τιμολόγιο.',
                                                    'size' => 'Δεν προστέθηκε: όριο 8 σελίδων ή 10 MB.',
                                                    'unavailable' => 'Η ανάλυση δεν είναι διαθέσιμη.',
                                                    default => 'Δεν ολοκληρώθηκε η ανάλυση. Το PDF παραμένει διαθέσιμο.',
                                                } }}
                                                @elseif($entry) Σε αναμονή ανάλυσης
                                                @elseif($kind === 'agreement') Συμφωνητικό · δεν θα αναλυθεί
                                                @elseif($pair[1]-$pair[0]+1 > 8) Πάνω από 8 σελίδες · μόνο λήψη
                                                @elseif($kind === 'unknown') Δεν αναγνωρίστηκε τύπος · επίλεξέ το μόνο αν είναι τιμολόγιο
                                                @else Προτεινόμενο τιμολόγιο
                                                @endif
                                            </small>
                                        </span>
                                    </label>
                                    <a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id,$part]) }}">Λήψη PDF {{ $part }}</a>
                                </li>
                            @endforeach
                        </ol>
                    </fieldset>
                    @error('parts') <p role="alert">{{ $message }}</p> @enderror
                    @error('parts.*') <p role="alert">{{ $message }}</p> @enderror
                    @if($localScanner && collect($batch->ranges)->contains(fn ($range,$key) => !$imports->has($key+1) && ($importKinds[$key]??null)!=='agreement' && $range[1]-$range[0]+1<=8))
                        <button class="iai-work-primary" type="submit">Ανάλυση και προσθήκη επιλεγμένων</button>
                    @endif
                    @if(\App\Services\PdfInvoiceBatchAnalysisPolicy::usesClaude((int)$client->company_id))
                        <p><small>Μόνο τα επιλεγμένα PDF αποστέλλονται στην υπηρεσία Claude της Anthropic για ανάλυση.</small></p>
                    @endif
                    <p><small>Τα αποτελέσματα μπαίνουν στη λίστα για έλεγχο. Δεν γίνεται αποστολή σε ERP ή myDATA.</small></p>
                </form>
                <link rel="stylesheet" href="{{ asset('css/invoiceai-pdf-review.css').'?v=5' }}">
                @if($pendingAnalysis)
                    <script>
                        window.setTimeout(async function waitForAnalysis() {
                            try {
                                const r = await fetch(@json($stageUrl), {cache:'no-store', credentials:'same-origin', headers:{Accept:'application/json'}});
                                if (r.ok && !(await r.json()).analysisPending) { location.reload(); return; }
                            } catch {}
                            window.setTimeout(waitForAnalysis, 2500);
                        }, 1800);
                    </script>
                @endif
            @elseif($batch->state === 'ready')
                <h2>Έτοιμα {{ count($batch->ranges) }} χωριστά PDF</h2>
                <p>Δεν δημιουργήθηκαν λογιστικές εγγραφές. Τα αρχεία είναι διαθέσιμα για έλεγχο και για τη συνηθισμένη ανάλυση τιμολογίου.</p>
                <ol>
                    @foreach($batch->ranges as $pair)
                        <li><a href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id,$loop->iteration]) }}">Λήψη PDF {{ $loop->iteration }}</a>
                            · {{ $pair[0] === $pair[1] ? 'Σελίδα '.$pair[0] : 'Σελίδες '.$pair[0].'–'.$pair[1] }}</li>
                    @endforeach
                </ol>
            @else
                <h2>Δεν ολοκληρώθηκε ο χωρισμός</h2>
                <p>Βεβαιώσου ότι το PDF ανοίγει χωρίς κωδικό και έχει έως 200 σελίδες. Μπορείς να κατεβάσεις το αρχικό και να ξεκινήσεις νέα παρτίδα.</p>
                <a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id]) }}">Λήψη πρωτοτύπου</a>
            @endif
            @unless($pending)
                <details style="margin-top:16px"><summary>Αφαίρεση παρτίδας</summary>
                    <form method="post" action="{{ route('accounting.clients.pdf-batches.destroy', [$client->id,$batch->id]) }}" class="iai-erp-form">
                        @csrf @method('DELETE')
                        <label><span><input type="checkbox" name="delete_pdf_batch" value="1" required> Διαγραφή του αρχείου και των χωριστών PDF από την παρτίδα</span></label>
                        <button class="iai-work-secondary" type="submit">Αφαίρεση</button>
                    </form>
                </details>
            @endunless
        </section>
        @if($pending)
            <script>
                const marker = document.querySelector('[data-pdf-progress]');
                const statusUrl = @json($stageUrl);
                async function batchProgress() {
                    try {
                        const res = await fetch(statusUrl, {credentials: 'same-origin', headers:{Accept:'application/json'}, cache:'no-store'});
                        if (res.ok) {
                            const info = await res.json();
                            if (['review','ready','failed'].includes(info.state)) { window.location.reload(); return; }
                            if (info.pages && info.state === 'scanning') marker.textContent = 'Ελέγχθηκαν '+info.processed+' από '+info.pages+' σελίδες.';
                        }
                    } catch {}
                    window.setTimeout(batchProgress, 3000);
                }
                window.setTimeout(batchProgress, 1200);
            </script>
        @endif
    @endif
@stop
