@extends('workspace.layout')
@section('title', 'Τιμολόγια')
@section('workspace')
    <header class="iai-work-head">
        <div><span class="iai-eyecap">WORKSPACE / INVOICES</span><h1>{{ $client ? 'Παραστατικά: '.$client->name : 'Τιμολόγια' }}</h1><p>Αναζήτησε ένα παραστατικό και άνοιξέ το για έλεγχο ή αποστολή στο SoftOne.</p></div>
        <a class="iai-work-primary" href="{{ route('invoices.create', $client ? ['client' => $client->id] : []) }}">+ Νέα μεταφόρτωση</a>
    </header>
    @if($office)<p><a class="iai-work-link" href="{{ route('accounting.clients.index') }}">← Πελάτες γραφείου</a></p>@endif
    <section class="iai-work-panel">
        <div class="iai-list-head">
            <h2>Αρχεία εταιρείας</h2>
            <form method="get" action="{{ route('invoices.index') }}" class="iai-invoice-filter">
                @if($client)<input type="hidden" name="client" value="{{ $client->id }}">@endif
                <label class="iai-search"><input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Εκδότης ή αριθμός" aria-label="Αναζήτηση τιμολογίων"></label>
                <button class="iai-work-primary">Αναζήτηση</button>
                @if($search)<a class="iai-work-link" href="{{ route('invoices.index', $client ? ['client' => $client->id] : []) }}">Καθαρισμός</a>@endif
            </form>
        </div>
        @if($invoices->count())
            <div class="iai-scroll"><table>
                <thead><tr><th>Εκδότης</th><th>Παραστατικό</th><th>Ημερομηνία</th><th>Σύνολο</th></tr></thead>
                <tbody>
                    @foreach($invoices as $invoice)
                        <tr>
                            <th scope="row"><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->issuer_name ?: 'Χωρίς εκδότη' }}</a></th>
                            <td>{{ $invoice->invoice_number ?: '—' }}</td>
                            <td>{{ $invoice->invoice_date?->format('d/m/Y') ?: '—' }}</td>
                            <td>{{ $invoice->currency ? money_el($invoice->grand_total, $invoice->currency) : number_el($invoice->grand_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <div class="iai-work-empty"><strong>{{ $search ? 'Δεν βρέθηκε αποτέλεσμα' : 'Δεν υπάρχουν ακόμη τιμολόγια' }}</strong></div>
        @endif
        @if($invoices->hasPages())
            <nav class="iai-pagination" aria-label="Σελίδες αποτελεσμάτων">
                @if($invoices->onFirstPage()) <span></span>
                @else <a class="iai-work-link" rel="prev" href="{{ $invoices->previousPageUrl() }}">← Προηγούμενη</a>@endif
                <span>Σελίδα {{ $invoices->currentPage() }} από {{ $invoices->lastPage() }}</span>
                @if($invoices->hasMorePages()) <a class="iai-work-link" rel="next" href="{{ $invoices->nextPageUrl() }}">Επόμενη →</a>
                @else <span></span>@endif
            </nav>
        @endif
    </section>
@stop
