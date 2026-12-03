<section class="iai-work-panel iai-erp-panel" aria-labelledby="erp-title">
    <div class="iai-list-head">
        <div><span class="iai-eyecap">ERP / SOFTONE</span><h2 id="erp-title">Αποστολή στο SoftOne</h2></div>
        <a class="iai-work-link" href="{{ route('company.softone') }}">Ρυθμίσεις SoftOne →</a>
    </div>
    @if($softone['demo'])
        <p class="iai-review-note">Προσομοίωση. Δεν θα αποσταλούν δεδομένα στο SoftOne.</p>
    @endif
    @if($softone['status'] === 'sent')
        <p role="status" class="iai-alert iai-alert--ok">{{ $softone['demo'] ? 'Η προσομοίωση ολοκληρώθηκε' : 'Καταχωρήθηκε στο SoftOne' }} · {{ $softone['remoteId'] }}</p>
    @elseif($softone['status'])
        <p role="status" class="iai-alert">Υπάρχει απόπειρα καταχώρησης χωρίς επιβεβαίωση. Ελέγξτε το SoftOne. Η εκ νέου αποστολή έχει αποκλειστεί.</p>
    @elseif($softone['blocked'])
        <p class="iai-review-note">{{ $softone['blocked'] }}</p>
        <button type="button" class="iai-work-primary" disabled>Αποστολή στο SoftOne</button>
    @else
        @if($errors->any())<ul class="iai-alert" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        <form class="iai-erp-form" method="post" action="{{ route('invoices.softone.send', $invoice) }}">
            @csrf
            <div data-invoiceai-softone>
                <script type="application/json">{!! json_encode($softone + ['previous' => ['supplier' => is_scalar(old('supplier_id')) ? old('supplier_id') : '', 'payment' => is_scalar(old('payment_id')) ? old('payment_id') : '', 'lines' => is_array(old('lines')) ? old('lines') : []]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
                <noscript>Η αντιστοίχιση και αποστολή χρειάζονται JavaScript.</noscript>
            </div>
        </form>
    @endif
</section>
