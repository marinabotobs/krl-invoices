@extends('workspace.layout')
@section('title', 'Μεταφόρτωση')
@section('workspace')
    @include('partials.trial-status', ['company' => current_company()])
    <div class="iai-work-head">
        <div><span class="iai-eyecap">WORKSPACE / UPLOAD</span>
        <h1>Μεταφόρτωση τιμολογίων</h1>
        <p>Πρόσθεσε τα αρχεία σου και έλεγξε τα εξαγόμενα στοιχεία πριν τα χρησιμοποιήσεις.</p></div>
        <a class="iai-work-link" href="{{ route('dashboard') }}">← Επισκόπηση</a>
    </div>
    @if($errors->any())
        <div class="iai-alert" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="iai-upload-layout">
        <form class="iai-work-panel" action="{{ route('invoices.store') }}" method="post" enctype="multipart/form-data">
            @csrf
            <div data-invoiceai-upload>
                <label for="fallback-invoice-files">Αρχεία PDF, JPG ή PNG, έως 10 MB ανά αρχείο</label>
                <input id="fallback-invoice-files" type="file" name="invoice_files[]" required multiple accept=".pdf,.jpg,.jpeg,.png">
                <button type="submit">Εξαγωγή δεδομένων</button>
            </div>
        </form>
        <aside class="iai-work-panel iai-upload-help">
            <h2>Πριν ανεβάσεις αρχείο</h2>
            @if($usesSyntheticSample)
                @if($localScanning)
                    <p>Πραγματική ανάγνωση PDF (έως 8 σελίδες) και εικόνων στο Mac mini, ένα αρχείο τη φορά. Τα αρχεία δεν αποστέλλονται σε εξωτερική υπηρεσία. Το SoftOne παραμένει προσομοίωση.</p>
                @else
                    <p>Τοπική προσομοίωση. Δέχεται μόνο το συνθετικό δείγμα και δεν στέλνει τίποτα εκτός Mac mini.</p>
                @endif
                @if($sampleAvailable)
                    <form method="post" action="{{ route('invoices.store') }}" class="iai-erp-test">
                        @csrf
                        <input type="hidden" name="use_demo_sample" value="1">
                        <button type="submit" class="iai-work-primary">Χρήση συνθετικού δείγματος</button>
                    </form>
                @endif
            @else
                <p>Το περιεχόμενο αποστέλλεται στην Anthropic για την εξαγωγή. Έλεγξε το αποτέλεσμα πριν από λογιστική χρήση.</p>
            @endif
            <a href="{{ route('legal.privacy') }}">Πολιτική Απορρήτου</a>
            <hr>
            <p>Θες να δεις τη ροή χωρίς δικό σου αρχείο;</p>
            <a href="{{ route('demo') }}">Άνοιξε το συνθετικό δείγμα →</a>
        </aside>
    </div>
@stop
