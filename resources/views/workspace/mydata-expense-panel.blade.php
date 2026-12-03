@php
    $mydataDocumentation = 'https://www.aade.gr/sites/default/files/2026-09/myDATA%20API%20Documentation%20v2.0.2_official_erp_1.pdf';
@endphp
<section class="iai-review-panel iai-mydata-panel" aria-labelledby="mydata-expense-title" id="mydata-expense">
    <header class="iai-review-panel-head">
        <div>
            <h2 id="mydata-expense-title">Προσχέδιο χαρακτηρισμού εξόδων myDATA</h2>
            <p>Προετοιμασία για τον λογιστή, από την πλευρά του λήπτη. Δεν γίνεται διαβίβαση στην ΑΑΔΕ.</p>
        </div>
    </header>
    @if($invoice->mydata_sandbox_cancelled_at)
        <p class="iai-review-empty">Το παραστατικό ακυρώθηκε στο myDATA Sandbox και δεν μπορεί να χαρακτηριστεί.</p>
    @elseif(in_array($invoice->mydata_sandbox_type, ['5.1','5.2'], true))
        <p class="iai-review-empty">Το πιστωτικό εξετάζεται χωριστά από το αρχικό τιμολόγιο. Ο χαρακτηρισμός πιστωτικών δεν είναι ενεργός.</p>
    @elseif(($orderConfirmation ?? null) !== null)
        <p class="iai-review-empty">Δεν είναι διαθέσιμο για επιβεβαίωση παραγγελίας. Χρειάζεται το αντίστοιχο τιμολόγιο.</p>
    @elseif(($recipientCheck ?? null) === 'mismatch')
        <p class="iai-review-empty">Το ΑΦΜ λήπτη δεν συμφωνεί με τον πελάτη. Δεν ανοίγει προσχέδιο εξόδου μέχρι να διορθωθεί η αντιστοίχιση του παραστατικού.</p>
    @elseif($invoice->lineItems->isEmpty())
        <p class="iai-review-empty">Δεν υπάρχουν αναγνωρισμένες γραμμές στο παραστατικό για να προετοιμαστεί χαρακτηρισμός.</p>
    @else
        @if(($issuerRegion['kind'] ?? 'review') !== 'domestic')
            <p class="iai-review-note">Για εκδότη εκτός Ελλάδας ή με μη επιβεβαιωμένη χώρα, ο λογιστής επιλέγει τον χαρακτηρισμό. Δεν προτείνεται αυτόματα κατηγορία myDATA.</p>
        @endif
        @if($localScan && !($localScan['complete'] ?? false))
            <p class="iai-review-note">Η ανάγνωση είναι μερική. Σύγκρινε τις γραμμές και τα ποσά με το πρωτότυπο πριν ετοιμάσεις το προσχέδιο.</p>
        @endif
        @php
            $expenseDraft = [
                'number' => $invoice->invoice_number,
                'currency' => $invoice->currency,
                'aiUrl' => \App\Services\MydataExpenseAiDraft::available($invoice, (int) auth()->user()->company_id)
                    ? route('invoices.mydata.ai-draft', $invoice) : null,
                'lines' => $invoice->lineItems->sortBy('id')->values()->map(fn ($line, $index) => [
                    'position' => $line->mydata_line_number ?? ($index + 1),
                    'description' => $line->description,
                    'amount' => $line->line_total,
                    'displayAmount' => $invoice->currency
                        ? money_el($line->line_total, $invoice->currency)
                        : number_el($line->line_total, 2),
                ])->all(),
            ];
        @endphp
        <div data-invoiceai-mydata-expense>
            <script type="application/json">{!! json_encode($expenseDraft, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
            <p class="iai-mydata-fallback">Για να συμπληρώσεις το τοπικό προσχέδιο, χρειάζεται JavaScript.</p>
        </div>
    @endif
    <p class="iai-mydata-docs">Τεκμηρίωση ΑΑΔΕ v2.0.2:
        <a href="{{ $mydataDocumentation }}#page=100" target="_blank" rel="noopener noreferrer">Κατηγορίες / τύποι (§§8.10–8.11)</a>
        <span aria-hidden="true">·</span>
        <a href="{{ $mydataDocumentation }}#page=58" target="_blank" rel="noopener noreferrer">Χαρακτηρισμός εξόδων (§5.9)</a>
        <span aria-hidden="true">·</span>
        <a href="{{ $mydataDocumentation }}#page=15" target="_blank" rel="noopener noreferrer">Διαβίβαση (§4.2.3)</a>
    </p>
</section>
