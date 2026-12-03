@extends('workspace.layout')
@section('title', 'Ιστορικό πληρωμών')
@section('workspace')
    <header class="iai-work-head">
        <div><h1>Ιστορικό πληρωμών</h1><p>Δείτε τις χρεώσεις και κατεβάστε τα παραστατικά συνδρομής.</p></div>
        <a class="iai-work-link" href="{{ route('billing.index') }}">← Χρεώσεις &amp; χρήση</a>
    </header>
    @php
        $history = collect($stripeInvoices)->map(function ($invoice) {
            $href=$invoice->invoice_pdf ?? null;
            return [
                'date'=>date_el(CarbonCarbon::createFromTimestamp($invoice->created)),
                'label'=>$invoice->lines->data[0]->description ?? 'Συνδρομή',
                'amount'=>money_el($invoice->amount_paid / 100, $invoice->currency ?? 'EUR'),
                'status'=>match($invoice->status) {
                    'paid'=>'Εξοφλημένο','open'=>'Ανοιχτό','draft'=>'Πρόχειρο','void'=>'Ακυρωμένο',
                    'uncollectible'=>'Μη εισπράξιμο',default=>'Σε αναμονή',
                },
                'pdf'=>is_string($href) && parse_url($href,PHP_URL_SCHEME)==='https' ? $href : null,
            ];
        })->values()->all();
    @endphp
    <div data-invoiceai-billing-history>
        <script type="application/json">{!! json_encode($history, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <div class="iai-work-panel iai-scroll">
            @if($history)
                <table><thead><tr><th>Ημερομηνία</th><th>Περιγραφή</th><th>Ποσό</th><th>Κατάσταση</th><th>Αρχείο</th></tr></thead>
                    <tbody>@foreach($history as $payment)<tr><td>{{ $payment['date'] }}</td><td>{{ $payment['label'] }}</td><td>{{ $payment['amount'] }}</td><td>{{ $payment['status'] }}</td><td>@if($payment['pdf'])<a href="{{ $payment['pdf'] }}" rel="noopener" target="_blank">PDF</a>@endif</td></tr>@endforeach</tbody>
                </table>
            @else
                <p>Δεν βρέθηκαν πληρωμές.</p>
            @endif
        </div>
    </div>
@stop
