@extends('workspace.layout')
@section('title', 'Ανάλυση τιμολογίου')
@section('css')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-upload.css') }}?v={{ @filemtime(public_path('css/invoiceai-upload.css')) ?: '1' }}">
@stop
@section('workspace')
    @include('partials.trial-status', ['company' => current_company()])
    <header class="iai-intake-head">
        <a class="iai-work-link" href="{{ $client ? route('invoices.index', ['client' => $client->id]) : route('invoices.index') }}">← {{ $client ? 'Παραστατικά πελάτη' : 'Όλα τα τιμολόγια' }}</a>
        <span class="iai-eyecap">{{ $localScanning ? 'Τοπική ανάγνωση' : ($usesSyntheticSample ? 'Προσομοίωση' : 'Νέο παραστατικό') }}</span>
        <h1>Ανάλυση τιμολογίου</h1>
        @if($client && auth()->user()->isAdmin() && \App\Services\PdfInvoiceBatchProcessor::available((int) $client->company_id))
            <p><a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.index', $client->id) }}">Μαζικό PDF τιμολογίων</a></p>
        @endif
        @if($client)<p><strong>Πελάτης: {{ $client->name }}</strong> · <a href="{{ route('accounting.clients.index') }}">Αλλαγή πελάτη</a></p>@endif
        <p>Ανέβασε το αρχείο, έλεγξε τις γραμμές και αποφάσισε αν θα το στείλεις στο ERP.</p>
    </header>
    <ol class="iai-intake-steps" aria-label="Βήματα ανάλυσης">
        <li aria-current="step"><b aria-hidden="true">1</b> Ανέβασμα</li>
        <li><b aria-hidden="true">2</b> Έλεγχος στοιχείων</li>
        <li><b aria-hidden="true">3</b> ERP · προαιρετικά</li>
    </ol>
    @if($errors->any())
        <div class="iai-alert" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="iai-upload-layout iai-intake-grid">
        <form class="iai-work-panel iai-intake-form" action="{{ route('invoices.store') }}" method="post" enctype="multipart/form-data">
            @csrf
            @if($client)<input type="hidden" name="accounting_client_id" value="{{ $client->id }}">@endif
            <h2>{{ $usesSyntheticSample && ! $localScanning ? 'Ανάλυση δείγματος' : 'Προσθήκη αρχείου' }}</h2>
            @if($usesSyntheticSample && ! $localScanning)
                <p>Η προεπισκόπηση δέχεται μόνο το συνθετικό δείγμα.</p>
                @if($sampleAvailable)
                    <button type="submit" class="iai-work-primary" name="use_demo_sample" value="1">Ανάλυση συνθετικού δείγματος</button>
                @else
                    <a class="iai-work-secondary" href="{{ route('demo') }}">Άνοιγμα δημόσιου demo</a>
                @endif
            @else
                <p>{{ $localScanning ? 'Ένα PDF (έως 8 σελίδες) ή μία εικόνα ανά ανάλυση.' : 'Ανέβασε ένα ή περισσότερα PDF ή εικόνες.' }}</p>
                <div data-invoiceai-upload data-mode="{{ $localScanning ? 'local' : 'remote' }}">
                    <label for="fallback-invoice-files">Αρχεία PDF, JPG ή PNG, έως 10 MB ανά αρχείο</label>
                    <input id="fallback-invoice-files" type="file" name="invoice_files[]" required @unless($localScanning) multiple @endunless accept=".pdf,.jpg,.jpeg,.png">
                    <button type="submit" class="iai-work-primary">Ανάλυση τιμολογίου</button>
                </div>
            @endif
        </form>
        <aside class="iai-work-panel iai-upload-help iai-intake-help">
            <h2>Τι διαβάζει το InvoiceAI</h2>
            <dl>
                <div><dt>Γραμμές και ποσά</dt><dd>Διαβάζονται από το αρχείο. {{ $localScanning && config('softone.local_invoice_ai') ? 'Για άγνωστες μορφές δοκιμάζεται τοπικό AI.' : '' }} Σύγκρινέ τα με το πρωτότυπο πριν την καταχώριση.</dd></div>
                @if($localScanning)
                    <div><dt>QR παραστατικού</dt><dd>Εμφανίζεται χωριστά, αν εντοπιστεί. Δεν ανοίγει αυτόματα και δεν αντλούνται γραμμές από τον σύνδεσμο.</dd></div>
                @endif
            </dl>
            @if($localScanning)
                <p class="iai-intake-privacy"><strong>Ανάγνωση στο Mac mini.</strong> Το αρχείο δεν αποστέλλεται σε εξωτερική υπηρεσία. Το SoftOne παραμένει σε προσομοίωση.</p>
            @elseif($usesSyntheticSample)
                <p class="iai-intake-privacy">Το συνθετικό δείγμα δεν αποστέλλεται σε εξωτερική υπηρεσία.</p>
            @else
                <p class="iai-intake-privacy">Το περιεχόμενο αποστέλλεται στην Anthropic για την εξαγωγή.</p>
            @endif
            <a href="{{ route('legal.privacy') }}">Πολιτική Απορρήτου</a>
            @if($sampleAvailable && $localScanning)
                <form method="post" action="{{ route('invoices.store') }}" class="iai-intake-sample">
                    @csrf
            @if($client)<input type="hidden" name="accounting_client_id" value="{{ $client->id }}">@endif
                    <button type="submit" class="iai-work-secondary" name="use_demo_sample" value="1">Χρήση συνθετικού δείγματος</button>
                </form>
            @elseif(!$usesSyntheticSample)
                <a class="iai-intake-sample" href="{{ route('demo') }}">Δοκιμή χωρίς δικό σου αρχείο →</a>
            @endif
        </aside>
    </div>
@stop
