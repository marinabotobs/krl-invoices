@extends('workspace.layout')
@section('title', 'Παραστατικά')
@section('workspace')
    <div data-invoiceai-invoice-directory>
        <script type="application/json">{!! json_encode($directory, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <header class="iai-work-head">
            <div><h1>Παραστατικά</h1>@if($directory['clientName'])<p>Πελάτης: {{ $directory['clientName'] }}</p>@endif</div>
            @if($directory['export'])<a class="iai-work-secondary" href="{{ $directory['export'] }}">Εξαγωγή CSV</a>@endif
            <a class="iai-work-primary" href="{{ $directory['upload'] }}">Νέα μεταφόρτωση</a>
        </header>
        @if($directory['clients'])<p><a class="iai-work-link" href="{{ $directory['clients'] }}">Πελάτες γραφείου</a></p>@endif
        <section class="iai-work-panel">
            <form method="get" action="{{ $directory['index'] }}">
                @if($directory['clientId'])<input type="hidden" name="client" value="{{ $directory['clientId'] }}">@endif
                <label>Εκδότης ή αριθμός <input name="q" value="{{ $directory['query'] }}" maxlength="100"></label>
                <button>Αναζήτηση</button>
                @if($directory['query'])<a href="{{ $directory['clear'] }}">Καθαρισμός</a>@endif
            </form>
            @forelse($directory['rows'] as $row)
                <p><a href="{{ $row['url'] }}">{{ $row['issuer'] }} {{ $row['number'] }}</a> · {{ $row['uploaded'] }} · {{ $row['amount'] ?? '—' }} · {{ ['credit'=>'Πιστωτικό myDATA','cancelled'=>'Ακυρώθηκε στο myDATA Sandbox','order'=>'Επιβεβαίωση παραγγελίας','review'=>'Χρειάζεται έλεγχο','uploaded'=>'Ανέβηκε','analyzed'=>'Αναλύθηκε'][$row['state']] }} @if($row['erp']) · {{ ['sent'=>'Καταχωρήθηκε στο SoftOne','simulation'=>'Προσομοίωση SoftOne','erp-pending'=>'Αποστολή χωρίς επιβεβαίωση','simulation-pending'=>'Εκκρεμεί προσομοίωση'][$row['erp']] }}@endif</p>
            @empty
                <p>{{ $directory['query'] ? 'Δεν βρέθηκε αποτέλεσμα.' : 'Δεν υπάρχουν ακόμη παραστατικά.' }}</p>
            @endforelse
            @if($directory['previous'])<a href="{{ $directory['previous'] }}">Προηγούμενη</a>@endif
            @if($directory['next'])<a href="{{ $directory['next'] }}">Επόμενη</a>@endif
        </section>
    </div>
@stop
