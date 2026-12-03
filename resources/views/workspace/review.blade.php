@extends('workspace.layout')
@section('title', 'Έλεγχος τιμολογίου')
@section('workspace')
    @php
        $formatAmount = fn ($n) => $invoice->currency ? money_el($n, $invoice->currency) : number_el($n, 2);
        $hasFile = $invoice->fileDisk() !== null;
        $extension = strtolower(pathinfo($invoice->original_filename ?? '', PATHINFO_EXTENSION));
    @endphp
    <header class="iai-work-head">
        <div><span class="iai-eyecap">WORKSPACE / REVIEW</span>
            <h1>Έλεγχος τιμολογίου</h1>
            <p>{{ $invoice->invoice_number ?: 'Χωρίς αριθμό' }} · {{ $invoice->invoice_date?->format('d/m/Y') ?: 'Χωρίς ημερομηνία' }}</p>
        </div>
        <a class="iai-work-link" href="{{ route('invoices.index') }}">← Όλα τα τιμολόγια</a>
    </header>
    <p class="iai-review-note">Σύγκρινε τα εξαγόμενα στοιχεία με το πρωτότυπο πριν τα χρησιμοποιήσεις.</p>
    @if(!$invoice->totals_match)
        <p class="iai-alert" role="alert">Τα υπολογισμένα σύνολα δεν συμφωνούν. Έλεγξε τις γραμμές, τον ΦΠΑ, τις εκπτώσεις και τις λοιπές χρεώσεις.</p>
    @endif
    <div class="iai-review-layout">
        <section class="iai-work-panel iai-review-source" aria-labelledby="review-original">
            <h2 id="review-original">Πρωτότυπο</h2>
            @if($hasFile)
                @if($extension === 'pdf')
                    <iframe src="{{ route('invoices.file', $invoice) }}" title="Πρωτότυπο PDF τιμολογίου"></iframe>
                @elseif(in_array($extension, ['png','jpg','jpeg'], true))
                    <img src="{{ route('invoices.file', $invoice) }}" alt="Πρωτότυπο τιμολογίου" loading="lazy">
                @endif
                <a class="iai-work-link" target="_blank" rel="noopener" href="{{ route('invoices.file', $invoice) }}">Άνοιγμα πρωτοτύπου ↗</a>
            @else
                <p>Το αρχείο δεν είναι διαθέσιμο.</p>
            @endif
        </section>
        <section class="iai-work-panel iai-review-data" aria-labelledby="review-data">
            <h2 id="review-data">Εξαγόμενα στοιχεία</h2>
            <div class="iai-parties">
                @foreach([['Εκδότης', $invoice->issuer_name, $invoice->issuer_vat, $invoice->issuer_address], ['Λήπτης', $invoice->customer_name, $invoice->customer_vat, $invoice->customer_address]] as [$label, $name, $vat, $address])
                    <section><h3>{{ $label }}</h3><strong>{{ $name ?: '—' }}</strong>@if($vat)<p>ΑΦΜ: {{ $vat }}</p>@endif @if($address)<p>{{ $address }}</p>@endif</section>
                @endforeach
            </div>
            <h3>Γραμμές ειδών</h3>
            @if($invoice->lineItems->isNotEmpty())
                <div class="iai-scroll"><table>
                    <thead><tr><th>Περιγραφή</th><th>Ποσότητα</th><th>Μονάδα</th><th>ΦΠΑ</th><th>Σύνολο</th></tr></thead>
                    <tbody>@foreach($invoice->lineItems as $item)
                        <tr><th scope="row">{{ $item->description }}</th><td>{{ $item->quantity }}</td><td>{{ $formatAmount($item->unit_price) }}</td><td>{{ $item->vat_rate === null ? '—' : number_el($item->vat_rate, 2).'%' }}</td><td>{{ $formatAmount($item->line_total) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @else
                <p>Δεν βρέθηκαν γραμμές ειδών.</p>
            @endif
            @foreach([['Εκπτώσεις', $invoice->discounts], ['Λοιπές χρεώσεις', $invoice->otherCharges]] as [$label, $rows])
                @if($rows->isNotEmpty())
                    <h3>{{ $label }}</h3>
                    <dl class="iai-totals">@foreach($rows as $row)<div><dt>{{ $row->description }}</dt><dd>{{ $formatAmount($row->amount) }}</dd></div>@endforeach</dl>
                @endif
            @endforeach
            <dl class="iai-totals">
                @foreach([['Καθαρή αξία', 'subtotal', $invoice->subtotal], ['ΦΠΑ', 'vat_total', $invoice->vat_total], ['Πληρωτέο σύνολο', 'grand_total', $invoice->grand_total]] as [$label, $key, $amount])
                    <div><dt>{{ $label }}</dt><dd>{{ ($localScan['observed_totals'][$key] ?? true) ? $formatAmount($amount) : 'Δεν αναγνωρίστηκε' }}</dd></div>
                @endforeach
            </dl>
        </section>
    </div>
    @if($localScan)
        <section class="iai-work-panel iai-erp-panel" aria-labelledby="local-scan-title">
            <h2 id="local-scan-title">Τοπική ανάγνωση · {{ $localScan['source'] === 'pdf_text' ? 'Κείμενο PDF' : 'OCR' }}</h2>
            @unless($localScan['complete'])
                <p class="iai-alert">Ορισμένα στοιχεία δεν αναγνωρίστηκαν. Μην χρησιμοποιήσετε τα μη επιβεβαιωμένα ποσά ή πεδία.</p>
            @endunless
            @forelse($localScan['qr'] as $entry)
                <p><strong>QR {{ $loop->iteration }}</strong><br><code class="iai-qr-data">{{ $entry }}</code></p>
            @empty
                <p>Δεν ανιχνεύτηκε αναγνώσιμο QR.</p>
            @endforelse
            <details><summary>Κείμενο που διαβάστηκε από το αρχείο</summary><pre class="iai-qr-data" tabindex="0">{{ $localScan['text'] }}</pre></details>
        </section>
    @endif
    @if($softone)
        @include('workspace.softone-panel')
    @endif
    <details class="iai-delete">
        <summary>Διαγραφή τιμολογίου</summary>
        <p>Η διαγραφή του τιμολογίου και του αρχείου του δεν αναιρείται.</p>
        <form method="post" action="{{ route('invoices.destroy', $invoice) }}">@csrf @method('DELETE')<button type="submit">Οριστική διαγραφή</button></form>
    </details>
@stop
