@extends('workspace.layout')
@section('title', 'Έλεγχος τιμολογίου')
@section('css')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-review.css') }}?v={{ @filemtime(public_path('css/invoiceai-review.css')) ?: '1' }}">
@endsection
@section('workspace')
    @php
        $accountingClient = $invoice->accounting_client_id ? $invoice->accountingClient : null;
        $recipientCheck = \App\Services\InvoiceListStatus::recipientCheck($invoice);
        $issuerRegion = \App\Services\IssuerRegion::forInvoice($invoice);
        $formatAmount = fn ($n) => $invoice->currency ? money_el($n, $invoice->currency) : number_el($n, 2);
        $formatQuantity = fn ($n) => rtrim(rtrim(number_el($n, 4), '0'), ',');
        $hasFile = $invoice->fileDisk() !== null;
        $extension = strtolower(pathinfo($invoice->original_filename ?? '', PATHINFO_EXTENSION));
        $original = $hasFile ? route('invoices.file', $invoice) : null;
        $localIncomplete = $localScan && !$localScan['complete'];
        $qrCount = count($localScan['qr'] ?? []);
        $lineCount = $invoice->lineItems->count();
        $observed = $localScan['observed_totals'] ?? [];
        $aiRead = $localScan['ai'] ?? false;
        $observedLines = $localScan['observed_lines'] ?? [];
        $sandboxReceipt = isset($invoice->mydata_sandbox_mark);
        $sandboxCredit = $sandboxReceipt && in_array($invoice->mydata_sandbox_type, ['5.1','5.2'], true);
        $requiresAttention = $localIncomplete || !$invoice->totals_match || in_array($recipientCheck, ['mismatch', 'unknown'], true);
    @endphp
    <article class="iai-invoice-review" aria-labelledby="invoice-review-title">
        <a class="iai-review-back" href="{{ route('invoices.index', $accountingClient ? ['client' => $accountingClient->id] : []) }}">
            <span class="iai-review-back-icon">@include('partials.obs-icon', ['name' => 'arrow'])</span> {{ $accountingClient ? 'Παραστατικά πελάτη' : 'Όλα τα τιμολόγια' }}
        </a>
        <header class="iai-review-heading">
            <div class="iai-review-heading-copy">
                @if($accountingClient)<p class="iai-eyecap">Πελάτης: {{ $accountingClient->name }}</p>@endif
                <h1 id="invoice-review-title">{{ $orderConfirmation !== null ? 'Επιβεβαίωση παραγγελίας' : ($sandboxCredit ? 'Έλεγχος πιστωτικού' : 'Έλεγχος τιμολογίου') }}</h1>
                @if($orderConfirmation === null)<p class="iai-review-id">{{ $invoice->invoice_number ?: 'Χωρίς αριθμό' }} · {{ $invoice->invoice_date?->format('d/m/Y') ?: 'Χωρίς ημερομηνία' }}</p>@endif
            </div>
            @if($sandboxCredit && !empty($invoice->mydata_sandbox_correlated))
                <p class="iai-review-note">Συσχετίζεται με MARK {{ implode(', ', $invoice->mydata_sandbox_correlated) }}.</p>
            @endif
            @if($invoice->mydata_sandbox_cancelled_at)
                <p class="iai-alert">Ακυρώθηκε στο myDATA Sandbox.@if($invoice->mydata_sandbox_replaced_by) Νέο MARK: {{ $invoice->mydata_sandbox_replaced_by }}.@endif</p>
            @endif
            @if($sandboxReceipt)<p class="iai-review-note">Λήψη από myDATA Sandbox · MARK {{ $invoice->mydata_sandbox_mark }} · Δεν υπάρχει αρχικό PDF.</p>@endif
            <nav class="iai-review-actions" aria-label="Ενέργειες ελέγχου">
                @if(!empty($detailRows))
                    <a class="iai-work-secondary" href="#review-detail">Αναλυτικές χρεώσεις ({{ count($detailRows) }})</a>
                @endif
                @if($original)
                    <a class="iai-work-secondary" href="#review-original">@include('partials.obs-icon', ['name' => 'doc']) Πρωτότυπο</a>
                @endif
                @if(!$sandboxCredit && !$invoice->mydata_sandbox_cancelled_at && $orderConfirmation === null && $recipientCheck !== 'mismatch' && $invoice->lineItems->isNotEmpty())
                    <a class="iai-work-secondary" href="#mydata-expense">Προσχέδιο myDATA</a>
                @endif
                @if($softone)
                    <a class="iai-work-secondary iai-review-erp-jump" href="#review-erp">{{ $softone['status'] ? 'Κατάσταση SoftOne' : 'Ρυθμίσεις και αποστολή SoftOne' }} @include('partials.obs-icon', ['name' => 'arrow'])</a>
                @endif
            </nav>
        </header>

        @if($orderConfirmation !== null)
            <div class="iai-review-status iai-review-status--attention">
                @include('partials.obs-icon', ['name' => 'info'])
                <div><strong>Δεν είναι φορολογικό τιμολόγιο</strong><p>Το ίδιο το PDF αναφέρει ότι το τιμολόγιο εκδίδεται χωριστά από τον πωλητή. Τα ποσά εδώ είναι ενημερωτικά και δεν αποστέλλονται στο SoftOne.</p></div>
            </div>
        @else
        <div class="iai-review-status {{ $requiresAttention ? 'iai-review-status--attention' : '' }}" @if($requiresAttention) role="status" @endif>
            @include('partials.obs-icon', ['name' => $requiresAttention ? 'info' : 'review'])
            <div>
                <strong>{{ $requiresAttention ? 'Χρειάζεται έλεγχος' : 'Σύγκρινε τα στοιχεία με το πρωτότυπο' }}</strong>
                @if($recipientCheck === 'mismatch')
                    <p>Το ΑΦΜ λήπτη που διαβάστηκε δεν συμφωνεί με το ΑΦΜ του επιλεγμένου πελάτη. Έλεγξε το πρωτότυπο και τον πελάτη.</p>
                @elseif($recipientCheck === 'unknown')
                    <p>Δεν βρέθηκε ΑΦΜ λήπτη για σύγκριση με το ΑΦΜ του πελάτη.</p>
                @endif
                @if($aiRead)
                    <p>{{ $localScan['amounts_agree'] ? 'Οι γραμμές και τα σύνολα συμφωνούν αριθμητικά. Επιβεβαίωσε τα στοιχεία στο πρωτότυπο. Η αποστολή στο ERP είναι απενεργοποιημένη για αυτό το αποτέλεσμα.' : 'Οι γραμμές ή τα σύνολα δεν συμφωνούν πλήρως. Έλεγξε το πρωτότυπο. Η αποστολή στο ERP είναι απενεργοποιημένη.' }}</p>
                    @if($localScan['unconfirmed'])<p>Γραμμές που δεν εμφανίζονται επειδή δεν επιβεβαιώθηκαν στο κείμενο: {{ $localScan['unconfirmed'] }}.</p>@endif
                    @if($localScan['reverse_charge'])<p><strong>Ένδειξη reverse charge.</strong> Απαιτείται έλεγχος του φορολογικού χειρισμού.</p>@endif
                @elseif($localIncomplete)
                    <p>Ορισμένα πεδία δεν αναγνωρίστηκαν. Μην χρησιμοποιήσεις μη επιβεβαιωμένα ποσά ή πεδία.</p>
                @endif
                @if(!$aiRead && !$invoice->totals_match && !in_array(false, $observed, true))
                    <p>Τα υπολογισμένα σύνολα δεν συμφωνούν. Έλεγξε τις γραμμές, τον ΦΠΑ, τις εκπτώσεις και τις λοιπές χρεώσεις.</p>
                @elseif(!$requiresAttention)
                    <p>Η εμφάνιση των εξαγόμενων πεδίων δεν αποτελεί επιβεβαίωση του παραστατικού.</p>
                @endif
            </div>
        </div>

        @endif
        <div class="iai-review-columns">
            @if($orderConfirmation !== null)
                <section class="iai-review-panel" aria-labelledby="review-order-amounts">
                    <header class="iai-review-panel-head"><div><h2 id="review-order-amounts">Ποσά παραγγελίας</h2><p>Όπως αναγράφονται στο PDF.</p></div></header>
                    <dl class="iai-review-totals" aria-label="Ποσά παραγγελίας">
                        @foreach(['gross' => 'Σύνολο ειδών με ΦΠΑ', 'discount' => 'Έκπτωση', 'paid' => 'Πληρωμή με κάρτα'] as $key => $label)
                            <div @class(['iai-review-total-due' => $key === 'paid' && $orderConfirmation['reconciled']])>
                                <dt>{{ $label }}</dt><dd>{{ $orderConfirmation[$key] !== null ? money_el($orderConfirmation[$key] / 100) : 'Δεν αναγνωρίστηκε' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @else
            <section class="iai-review-panel iai-review-extracted" aria-labelledby="review-data">
                <header class="iai-review-panel-head">
                    <div>
                        <h2 id="review-data">Εξαγόμενα στοιχεία</h2>
                        <p>{{ $lineCount }} {{ $lineCount === 1 ? 'γραμμή' : 'γραμμές' }}</p>
                    </div>
                    @if($localScan)
                        <span class="iai-review-tag">Τοπικά · {{ $aiRead ? 'AI' : ($localScan['source'] === 'pdf_text' ? 'Κείμενο PDF' : 'OCR') }}</span>
                    @endif
                </header>

                <div class="iai-review-parties">
                    @foreach([['Εκδότης', $invoice->issuer_name, $invoice->issuer_vat, $invoice->issuer_address], ['Λήπτης', $invoice->customer_name, $invoice->customer_vat, $invoice->customer_address]] as [$label, $name, $vat, $address])
                        <section>
                            <h3>{{ $label }}</h3>
                            <strong>{{ $name ?: '—' }}</strong>
                            @if($vat)<p>ΑΦΜ: <span class="iai-review-number">{{ $vat }}</span></p>@endif
                            @if($address)<p>{{ $address }}</p>@endif
                            @if($loop->first)
                                <p data-issuer-region="{{ $issuerRegion['kind'] }}"><strong>{{ $issuerRegion['label'] }}</strong>@if($issuerRegion['country']) <span>({{ $issuerRegion['country'] }})</span>@endif</p>
                                <p>Ένδειξη από τα στοιχεία του εκδότη, όχι επιβεβαίωση ΑΦΜ ή φορολογικού χειρισμού.</p>
                            @endif
                        </section>
                    @endforeach
                </div>

                <h3 id="review-lines" class="iai-review-subtitle">{{ !empty($detailRows) ? 'Σύνοψη χρεώσεων' : 'Γραμμές τιμολογίου' }}</h3>
                @if(!empty($detailRows))<p>Η σύνοψη της πρώτης σελίδας δεν περιλαμβάνει ποσότητες και τιμές μονάδας. <a class="iai-work-link" href="#review-detail">Δες τις αναλυτικές χρεώσεις ↓</a></p>@endif
                @if($invoice->lineItems->isNotEmpty())
                    <table class="iai-review-table" aria-labelledby="review-lines" role="table">
                        <thead role="rowgroup">
                            <tr role="row">
                                <th scope="col" role="columnheader">Περιγραφή</th>
                                <th scope="col" role="columnheader">Ποσότητα</th>
                                <th scope="col" role="columnheader">Τιμή μονάδας</th>
                                <th scope="col" role="columnheader">ΦΠΑ</th>
                                <th scope="col" role="columnheader">Σύνολο</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach($invoice->lineItems as $item)
                                <tr role="row">
                                    <th scope="row" role="rowheader">{{ $item->description }}</th>
                                    <td role="cell"><span aria-hidden="true">Ποσότητα</span>{{ !$sandboxReceipt && ($observedLines[$loop->index]['quantity'] ?? true) ? $formatQuantity($item->quantity) : '—' }}</td>
                                    <td role="cell"><span aria-hidden="true">Τιμή μονάδας</span>{{ !$sandboxReceipt && ($observedLines[$loop->index]['unit_price'] ?? true) ? $formatAmount($item->unit_price) : '—' }}</td>
                                    <td role="cell"><span aria-hidden="true">ΦΠΑ</span>{{ $sandboxReceipt && $item->mydata_line_vat !== null ? $formatAmount($item->mydata_line_vat) : ($item->vat_rate === null ? '—' : $formatQuantity($item->vat_rate).'%') }}</td>
                                    <td role="cell"><span aria-hidden="true">Σύνολο</span><strong>{{ $formatAmount($item->line_total) }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="iai-review-empty">Δεν βρέθηκαν γραμμές στο παραστατικό.</p>
                @endif

                @foreach([['Εκπτώσεις', $invoice->discounts], ['Λοιπές χρεώσεις', $invoice->otherCharges]] as [$label, $rows])
                    @if($rows->isNotEmpty())
                        <h3 class="iai-review-subtitle">{{ $label }}</h3>
                        <dl class="iai-review-adjustments">@foreach($rows as $row)<div><dt>{{ $row->description }}</dt><dd>{{ $formatAmount($row->amount) }}</dd></div>@endforeach</dl>
                    @endif
                @endforeach

                <dl class="iai-review-totals" aria-label="Σύνολα τιμολογίου">
                    @foreach([['Καθαρή αξία', 'subtotal', $invoice->subtotal], ['ΦΠΑ', 'vat_total', $invoice->vat_total], ['Πληρωτέο σύνολο', 'grand_total', $invoice->grand_total]] as [$label, $key, $amount])
                        @php($found = $observed[$key] ?? true)
                        <div class="{{ $key === 'grand_total' ? 'iai-review-total-due' : '' }}">
                            <dt>{{ $label }}</dt>
                            <dd @class(['iai-review-unknown' => !$found])>{{ $found ? $formatAmount($amount) : 'Δεν αναγνωρίστηκε' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            @endif
            <section class="iai-review-panel iai-review-original" id="review-original" aria-labelledby="review-original-title" tabindex="-1">
                <header class="iai-review-panel-head">
                    <div>
                        <h2 id="review-original-title">Πρωτότυπο αρχείο</h2>
                        @if($hasFile && $invoice->original_filename)<p class="iai-review-filename">{{ $invoice->original_filename }}</p>@endif
                    </div>
                    @if($original)
                        <a class="iai-work-secondary" target="_blank" rel="noopener noreferrer" href="{{ $original }}">Άνοιγμα σε νέα καρτέλα</a>
                    @endif
                </header>
                @if($original && in_array($extension, ['pdf', 'png', 'jpg', 'jpeg'], true))
                    <div class="iai-review-document">
                        @if($extension === 'pdf')
                            <iframe src="{{ $original }}" title="Πρωτότυπο PDF τιμολογίου" loading="lazy"></iframe>
                        @else
                            <img src="{{ $original }}" alt="Πρωτότυπο τιμολογίου" loading="lazy">
                        @endif
                    </div>
                @elseif($original)
                    <p class="iai-review-empty">Δεν υπάρχει προεπισκόπηση για αυτόν τον τύπο αρχείου. Μπορείς να το ανοίξεις σε νέα καρτέλα.</p>
                @else
                    <p class="iai-review-empty">Το πρωτότυπο αρχείο δεν είναι διαθέσιμο.</p>
                @endif
            </section>
        </div>

        @if(!empty($detailRows))
            <section class="iai-review-panel" id="review-detail" aria-labelledby="review-detail-title" tabindex="-1">
                <header class="iai-review-panel-head"><div>
                    <h2 id="review-detail-title">Αναλυτικές χρεώσεις ({{ count($detailRows) }})</h2>
                    <p>Από τις σελίδες {{ $detailRows[0]['page'] }}–{{ $detailRows[array_key_last($detailRows)]['page'] }} του πρωτοτύπου. Δεν προστίθενται ξανά στη σύνοψη.</p>
                </div></header>
                <table class="iai-review-table" aria-labelledby="review-detail-title" role="table">
                    <thead role="rowgroup"><tr role="row">
                        @foreach(['Χρέωση', 'Ποσότητα', 'Τιμή μονάδας', 'ΦΠΑ (ποσό)', 'Σύνολο'] as $label)
                            <th scope="col" role="columnheader">{{ $label }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody role="rowgroup">
                        @foreach($detailRows as $row)
                            <tr role="row">
                                <th scope="row" role="rowheader">{{ $row['position'] }}. {{ $row['description'] }}</th>
                                <td role="cell"><span aria-hidden="true">Ποσότητα</span>{{ $formatQuantity($row['quantity']) }} {{ $row['unit'] }}</td>
                                <td role="cell"><span aria-hidden="true">Τιμή μονάδας</span>{{ rtrim(rtrim(number_el($row['price'], 6), '0'), ',') }} €</td>
                                <td role="cell"><span aria-hidden="true">ΦΠΑ (ποσό)</span>{{ $formatAmount($row['tax']) }}</td>
                                <td role="cell"><span aria-hidden="true">Σύνολο</span><strong>{{ $formatAmount($row['total']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        @if($localScan)
            <section class="iai-review-panel iai-review-scan" aria-labelledby="local-scan-title">
                <header class="iai-review-panel-head">
                    <div>
                        <h2 id="local-scan-title">QR και κείμενο σάρωσης</h2>
                        <p>Το QR είναι ξεχωριστό από τα εξαγόμενα πεδία. Το περιεχόμενό του δεν ανοίγει αυτόματα και δεν αποτελεί επαλήθευση.</p>
                    </div>
                </header>
                @if($qrCount)
                    <details class="iai-review-disclosure">
                        <summary>{{ $qrCount === 1 ? '1 QR από το πρωτότυπο' : $qrCount.' QR από το πρωτότυπο' }}</summary>
                        <ol class="iai-review-qr-list">
                            @foreach($localScan['qr'] as $entry)
                                <li class="iai-review-qr">
                                    <code class="iai-review-raw" data-iai-review-code>{{ $entry }}</code>
                                    <div data-iai-review-copy></div>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @else
                    <p class="iai-review-empty">Δεν ανιχνεύτηκε αναγνώσιμο QR.</p>
                @endif
                <details class="iai-review-disclosure">
                    <summary>Κείμενο που διαβάστηκε από το αρχείο</summary>
                    <pre class="iai-review-raw" tabindex="0">{{ $localScan['text'] }}</pre>
                </details>
            </section>
        @endif

        @include('workspace.mydata-expense-panel')

        @if($softone)
            <div class="iai-review-erp" id="review-erp" tabindex="-1">
                @include('workspace.softone-panel')
            </div>
        @endif

        <details class="iai-delete">
            <summary>Διαγραφή τιμολογίου</summary>
            <p>Η διαγραφή του τιμολογίου και του αρχείου του δεν αναιρείται.</p>
            <form method="post" action="{{ route('invoices.destroy', $invoice) }}">@csrf @method('DELETE')<button type="submit">Οριστική διαγραφή</button></form>
        </details>
    </article>
@stop
