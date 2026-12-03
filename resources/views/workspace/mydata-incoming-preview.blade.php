@extends('workspace.layout')
@section('title', 'Εισερχόμενα myDATA · επίδειξη')
@section('workspace')
    <header class="iai-work-head">
        <div>
            <h1>Εισερχόμενα τιμολόγια myDATA</h1>
            <p>Δοκιμαστική προβολή λήψης αγορών για έναν πελάτη λογιστικού γραφείου.</p>
        </div>
        <a class="iai-work-secondary" href="{{ route('accounting.clients.index') }}">Πελάτες γραφείου</a>
    </header>
    <p class="iai-alert">Προσομοίωση με συνθετικά δεδομένα. Δεν έγινε σύνδεση με την ΑΑΔΕ και δεν εισήχθησαν τιμολόγια.</p>
    <section class="iai-work-panel">
        <h2>Πελάτης επίδειξης</h2>
        <p>Στην πραγματική διασύνδεση, η λήψη γίνεται για την επιλεγμένη επιχείρηση με δικούς της κωδικούς myDATA API ή με εξουσιοδότηση προς το λογιστικό γραφείο.</p>
        @if($documents === null)
            <a class="iai-work-primary" href="{{ route('accounting.mydata.preview', ['sample' => 1]) }}">Φόρτωση δοκιμαστικών τιμολογίων</a>
        @else
            <p role="status">2 δοκιμαστικά τιμολόγια · Δεκέμβριος 2026</p>
            @foreach($documents as $doc)
                <details class="iai-work-panel">
                    <summary><strong>{{ $doc['number'] }}</strong> · {{ $doc['supplier'] }} · {{ money_el($doc['gross']) }}</summary>
                    <p>Ημερομηνία: {{ $doc['date'] }} · MARK: {{ $doc['mark'] }} (όχι πραγματικός αριθμός)</p>
                    <p>Καθαρή αξία {{ money_el($doc['net']) }} · ΦΠΑ {{ money_el($doc['vat']) }} · Σύνολο {{ money_el($doc['gross']) }}</p>
                    <ul>
                        @foreach($doc['lines'] as [$position, $net, $vat])
                            <li>Γραμμή {{ $position }}: καθαρή αξία {{ money_el($net) }}, ΦΠΑ {{ money_el($vat) }}</li>
                        @endforeach
                    </ul>
                    <p>Δομημένα στοιχεία, όχι το αρχικό PDF. Περιγραφές ειδών φαίνονται μόνο όταν παρέχονται στα δεδομένα.</p>
                </details>
            @endforeach
        @endif
    </section>
@stop
