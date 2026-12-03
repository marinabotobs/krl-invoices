@extends('workspace.layout')
@section('title', 'Πελάτες λογιστικού γραφείου')
@section('workspace')
    <header class="iai-work-head">
        <div><span class="iai-eyecap">Λογιστικό γραφείο · {{ $companyName }}</span>
            <h1>Πελάτες γραφείου</h1>
            <p>Διάλεξε πελάτη πριν ανεβάσεις παραστατικά. Κάθε πελάτης έχει τη δική του λίστα.</p></div>
        <a class="iai-work-secondary" href="{{ route('invoices.index') }}">Όλα τα τιμολόγια</a>
    </header>
    <div class="iai-upload-layout iai-accounting">
        <section class="iai-work-panel">
            <div class="iai-list-head"><div><h2>Πελατολόγιο</h2><p>{{ $clientCount }} {{ $clientCount === 1 ? 'πελάτης' : 'πελάτες' }}</p></div></div>
            @if($clients->isEmpty())
                <div class="iai-work-empty"><strong>Δεν έχεις προσθέσει πελάτες ακόμη</strong><p>Πρόσθεσε τον πρώτο για να ξεκινήσεις την ανάλυση των παραστατικών του.</p></div>
            @endif
            @foreach($clients as $client)
                <article class="iai-accounting-row">
                    <div><strong>{{ $client->name }}</strong>
                    <div>{{ $client->invoices_count }} {{ $client->invoices_count === 1 ? 'παραστατικό' : 'παραστατικά' }}@if($client->vat_number) · ΑΦΜ {{ $client->vat_number }}@endif</div></div>
                    <div class="iai-accounting-actions">
                        <a class="iai-work-primary" href="{{ route('invoices.create', ['client' => $client->id]) }}" aria-label="Ανέβασμα για {{ $client->name }}">Ανέβασμα</a>
                        <a class="iai-work-secondary" href="{{ route('invoices.index', ['client' => $client->id]) }}" aria-label="Παραστατικά: {{ $client->name }}">Παραστατικά</a>
                    </div>
                </article>
            @endforeach
            @if($clients->hasPages())
                <nav class="iai-pagination" aria-label="Σελίδες πελατολογίου">
                    <span>@if($clients->previousPageUrl())<a href="{{ $clients->previousPageUrl() }}">Προηγούμενη</a>@endif</span>
                    <span>{{ $clients->currentPage() }} / {{ $clients->lastPage() }}</span>
                    <span>@if($clients->nextPageUrl())<a href="{{ $clients->nextPageUrl() }}">Επόμενη</a>@endif</span>
                </nav>
            @endif
        </section>
        @if($canAdd)
            <section class="iai-work-panel iai-upload-help">
                <h2>Νέος πελάτης</h2>
                <form action="{{ route('accounting.clients.store') }}" method="POST" class="iai-accounting-form">
                    @csrf
                    <label>Επωνυμία
                        <input name="name" value="{{ old('name') }}" maxlength="180" required autocomplete="off">
                    </label>
                    @error('name')<p role="alert">{{ $message }}</p>@enderror
                    <label>ΑΦΜ (προαιρετικό)
                        <input name="vat_number" value="{{ old('vat_number') }}" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" autocomplete="off">
                    </label>
                    @error('vat_number')<p role="alert">{{ $message }}</p>@enderror
                    <button class="iai-work-primary" type="submit">Προσθήκη πελάτη</button>
                </form>
            </section>
        @endif
    </div>
@stop
