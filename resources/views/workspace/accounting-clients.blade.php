@extends('workspace.layout')
@section('title', 'Πελάτες λογιστικού γραφείου')
@section('workspace')
    @php
        $data = [
            'rows' => $clients->map(fn ($client) => [
                'id' => $client->id, 'name' => $client->name, 'vat' => $client->vat_number, 'count' => $client->invoices_count,
                'mydata' => (\App\Services\Aade\MydataSandboxReader::clientAvailable('sandbox') || \App\Services\Aade\MydataSandboxReader::clientAvailable('production')) && $canAdd && \Illuminate\Support\Facades\Route::has('accounting.clients.mydata')
                    ? route('accounting.clients.mydata', ['client' => $client->id]) : null,
                'pdfBatch' => $canAdd && \App\Services\PdfInvoiceBatchProcessor::available((int) auth()->user()->company_id)
                    ? route('accounting.clients.pdf-batches.index', $client->id) : null,
                'upload' => route('invoices.create', ['client' => $client->id]), 'documents' => route('invoices.index', ['client' => $client->id]),
            ])->all(),
            'total' => $clientCount, 'matched' => $clients->total(), 'page' => $clients->currentPage(),
            'lastPage' => $clients->lastPage(), 'previous' => $clients->previousPageUrl(), 'next' => $clients->nextPageUrl(),
            'name' => $companyName, 'query' => $query,
            'clientLimit' => $clientLimit ?? null, 'clientSlotsRemaining' => $clientSlotsRemaining ?? null,
            'clientLimitReached' => $clientLimitReached ?? false,
            'invoiceLimit' => $invoiceLimit ?? null, 'invoiceUsed' => $invoiceUsed ?? null,
            'unlimitedPreviewUploads' => $unlimitedPreviewUploads ?? false,
            'manualInvoiceContract' => $manualInvoiceContract ?? false,
            'index' => route('accounting.clients.index'), 'create' => route('accounting.clients.store'),
            'documents' => route('invoices.index'), 'token' => csrf_token(), 'canAdd' => $canAdd,
            'old' => ['name' => is_string(old('name')) ? old('name') : '', 'vat' => is_string(old('vat_number')) ? old('vat_number') : ''],
            'errors' => ['name' => $errors->first('name'), 'vat' => $errors->first('vat_number')],
        ];
    @endphp
    @if(\App\Services\SoftoneGateway::demo((int) auth()->user()->company_id))
        <p><a class="iai-work-secondary" href="{{ route('accounting.mydata.preview') }}">Εισερχόμενα myDATA · προβολή δείγματος</a></p>
    @endif
    <div data-invoiceai-office>
        <script type="application/json">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
        <header class="iai-work-head">
            <div><h1>Πελάτες γραφείου</h1><p>{{ $companyName }}</p></div>
            <a class="iai-work-secondary" href="{{ route('invoices.index') }}">Όλα τα παραστατικά</a>
        </header>
        <section class="iai-work-panel">
            <h2>Πελατολόγιο</h2>
            <form method="get" action="{{ route('accounting.clients.index') }}">
                <label>Επωνυμία ή ΑΦΜ <input name="q" value="{{ $query }}" maxlength="100"></label>
                <button type="submit">Αναζήτηση</button>
                @if($query)<a href="{{ route('accounting.clients.index') }}">Καθαρισμός</a>@endif
            </form>
            @forelse($clients as $client)
                <p><strong>{{ $client->name }}</strong>
                    <a href="{{ route('invoices.create', ['client' => $client->id]) }}" aria-label="Ανέβασμα για {{ $client->name }}">Ανέβασμα</a>
                    · <a href="{{ route('invoices.index', ['client' => $client->id]) }}">Παραστατικά</a>
                    @if((\App\Services\Aade\MydataSandboxReader::clientAvailable('sandbox') || \App\Services\Aade\MydataSandboxReader::clientAvailable('production')) && $canAdd && \Illuminate\Support\Facades\Route::has('accounting.clients.mydata'))
                        · <a href="{{ route('accounting.clients.mydata', ['client' => $client->id]) }}">myDATA Sandbox</a>
                    @endif</p>
            @empty
                <p>{{ $query ? 'Δεν βρέθηκαν πελάτες.' : 'Δεν έχουν προστεθεί πελάτες.' }}</p>
            @endforelse
            @if($clients->hasPages())
                <nav aria-label="Σελίδες πελατολογίου">
                    @if($clients->previousPageUrl())<a href="{{ $clients->previousPageUrl() }}">Προηγούμενη</a>@endif
                    @if($clients->nextPageUrl())<a href="{{ $clients->nextPageUrl() }}">Επόμενη</a>@endif
                </nav>
            @endif
            @if($canAdd && !($clientLimitReached ?? false))
                <form action="{{ route('accounting.clients.store') }}" method="POST" class="iai-accounting-form">
                    @csrf
                    <label>Επωνυμία <input name="name" value="{{ old('name') }}" maxlength="180" required></label>
                    @error('name')<p role="alert">{{ $message }}</p>@enderror
                    <label>ΑΦΜ (προαιρετικό) <input name="vat_number" value="{{ old('vat_number') }}" inputmode="numeric" pattern="[0-9]{9}" maxlength="9"></label>
                    @error('vat_number')<p role="alert">{{ $message }}</p>@enderror
                    <button class="iai-work-primary" type="submit">Προσθήκη πελάτη</button>
                </form>
            @endif
        </section>
    </div>
@stop
