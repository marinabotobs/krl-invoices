@extends('workspace.layout')
@section('title', 'ΑΑΔΕ myDATA · Sandbox')
@section('workspace')
    <header class="iai-work-head"><div><h1>ΑΑΔΕ myDATA · Sandbox</h1>
        <p>Μόνο ανάγνωση στο επίσημο δοκιμαστικό περιβάλλον. Δεν δημιουργούνται παραστατικά ούτε διαβιβάζονται χαρακτηρισμοί.</p>
    </div></header>
    <section class="iai-work-panel">
        @if(!$configured)
            <p class="iai-alert">Εκκρεμούν κωδικοί myDATA REST API του δοκιμαστικού περιβάλλοντος και ο εγκεκριμένος ΑΦΜ λήπτη.</p>
            <a class="iai-work-secondary" href="https://aade.gr/mydata-ilektronika-biblia-aade/mydata/dokimastiko-periballon" target="_blank" rel="noopener noreferrer">Εγγραφή στο δοκιμαστικό περιβάλλον ΑΑΔΕ</a>
        @else
            <form method="post" action="{{ route('admin.mydata.sandbox.fetch') }}">
                @csrf
                <button class="iai-work-primary" type="submit">Λήψη από την ΑΑΔΕ Sandbox</button>
            </form>
            <p>Έως 25 τιμολόγια αγορών αγαθών και υπηρεσιών εσωτερικού (1.1 και 2.1), από τις τελευταίες 30 ημέρες.</p>
        @endif
        @if($requested && $configured && $result === null)
            <p class="iai-alert" role="alert">Δεν επιβεβαιώθηκε λήψη. Ελέγξτε τους δοκιμαστικούς κωδικούς, την εξουσιοδότηση και τη διαθεσιμότητα της ΑΑΔΕ.</p>
        @elseif($result !== null)
            @if($result['partial'])
                <p class="iai-alert">Η ΑΑΔΕ έχει επιπλέον δεδομένα. Προβάλλεται μόνο το πρώτο τμήμα.</p>
            @endif
            @forelse($result['documents'] as $doc)
                <details class="iai-work-panel">
                    <summary><strong>{{ $doc['number'] ?: 'Τιμολόγιο' }}</strong> · {{ $doc['supplier'] }} · {{ money_el($doc['gross']) }}</summary>
                    <p>MARK: {{ $doc['mark'] }} · {{ $doc['date'] }}</p>
                    <p>Καθαρή αξία {{ money_el($doc['net']) }} · ΦΠΑ {{ money_el($doc['vat']) }} · Σύνολο {{ money_el($doc['gross']) }}</p>
                    @foreach($doc['lines'] as [$position, $net, $vat])
                        <p>Γραμμή {{ $position }}: καθαρή αξία {{ money_el($net) }}, ΦΠΑ {{ money_el($vat) }}</p>
                    @endforeach
                    @if($doc['partialLines'])<p>Δεν προβάλλονται όλες οι γραμμές.</p>@endif
                </details>
            @empty
                <p role="status">Δεν βρέθηκαν τιμολόγια που να καλύπτουν τα φίλτρα σε αυτό το τμήμα της απόκρισης.</p>
            @endforelse
        @endif
    </section>
@stop
