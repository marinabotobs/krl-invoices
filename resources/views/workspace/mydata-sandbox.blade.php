@extends('workspace.layout')
@section('title', 'ΑΑΔΕ myDATA · Sandbox')
@section('workspace')
    @php
        $forClient = isset($client);
        $environment = $environment ?? 'sandbox';
        $production = $environment === 'production';
        $scope = $forClient ? ['client' => $client->id, 'environment' => $environment] : [];
        $fetchRoute = $forClient ? route('accounting.clients.mydata.fetch', $scope) : route('admin.mydata.sandbox.fetch');
        $clearRoute = $forClient ? route('accounting.clients.mydata', $scope) : route('admin.mydata.sandbox');
    @endphp
    <header class="iai-work-head"><div><h1>ΑΑΔΕ myDATA · {{ $production ? 'Παραγωγή' : 'Sandbox' }}</h1>
        <p>{{ $production ? 'Μόνο προβολή από το παραγωγικό περιβάλλον, χωρίς αποθήκευση ή διαβίβαση.' : 'Λήψη από το επίσημο δοκιμαστικό περιβάλλον, χωρίς διαβίβαση στην ΑΑΔΕ.' }}</p>
        @if($forClient)<p><strong>{{ $client->name }}</strong> · ΑΦΜ {{ $client->vat_number ?: 'δεν έχει οριστεί' }}</p>@endif
    </div>
    @if($forClient)<a class="iai-work-secondary" href="{{ route('accounting.clients.index') }}">Πελάτες γραφείου</a>@endif
    </header>
    @if($forClient)
        <section class="iai-work-panel" style="margin-bottom:16px">
            <h2>Ρυθμίσεις σύνδεσης πελάτη</h2>
            <nav aria-label="Περιβάλλον myDATA" class="iai-list-head">
                @foreach(['sandbox' => 'Δοκιμαστικό', 'production' => 'Παραγωγή'] as $mode => $label)
                    @if(in_array($mode, $availableEnvironments ?? ['sandbox'], true))
                        <a class="iai-work-secondary" @if($mode === $environment) aria-current="page" @endif
                           href="{{ route('accounting.clients.mydata', ['client' => $client->id, 'environment' => $mode]) }}">{{ $label }}</a>
                    @else
                        <span>{{ $label }} · μη ενεργό σε αυτή την εγκατάσταση</span>
                    @endif
                @endforeach
            </nav>
            <p>Χρησιμοποίησε κωδικούς myDATA API για το επιλεγμένο περιβάλλον και αυτόν τον πελάτη, όχι TAXISnet. Το κλειδί αποθηκεύεται κρυπτογραφημένο και δεν εμφανίζεται ξανά.</p>
            @if(!\App\Rules\Afm::isValid((string) $client->vat_number))
                <p class="iai-alert">Ο πελάτης χρειάζεται έγκυρο ΑΦΜ για να ενεργοποιηθεί η σύνδεση.</p>
            @else
                <form method="post" action="{{ route('accounting.clients.mydata.update', $scope) }}" class="iai-erp-form">
                    @csrf @method('PUT')
                    <label>Όνομα χρήστη myDATA
                        <input name="mydata_username" value="{{ $username ?? '' }}" required maxlength="250" autocapitalize="none" spellcheck="false" autocomplete="off">
                        @error('mydata_username')<small role="alert">{{ $message }}</small>@enderror
                    </label>
                    <label>Κλειδί myDATA API
                        <input type="password" name="mydata_subscription_key" @required(!($hasKey ?? false)) maxlength="250" autocomplete="new-password" placeholder="{{ !empty($hasKey) ? 'Αποθηκευμένο · κενό αν δεν αλλάζει' : '' }}">
                        @error('mydata_subscription_key')<small role="alert">{{ $message }}</small>@enderror
                    </label>
                    <button class="iai-work-secondary" type="submit">Αποθήκευση κωδικών</button>
                </form>
            @endif
        </section>
    @endif
    <section class="iai-work-panel">
        <h2>Εισερχόμενα τιμολόγια</h2>
        @if(!$configured)
            <p class="iai-alert">Εκκρεμούν κωδικοί myDATA REST API του επιλεγμένου περιβάλλοντος ή ο εγκεκριμένος ΑΦΜ λήπτη.</p>
            @unless($production)<a class="iai-work-secondary" href="https://aade.gr/mydata-ilektronika-biblia-aade/mydata/dokimastiko-periballon" target="_blank" rel="noopener noreferrer">Εγγραφή στο δοκιμαστικό περιβάλλον ΑΑΔΕ</a>@endunless
        @else
            <form method="post" action="{{ $fetchRoute }}">
                @csrf
                <button class="iai-work-primary" type="submit">Λήψη από την ΑΑΔΕ {{ $production ? 'Παραγωγή' : 'Sandbox' }}</button>
            </form>
            <p>Έως 25 παραστατικά εσωτερικού: τιμολόγια (1.1, 2.1) και πιστωτικά (5.1, 5.2), από τις τελευταίες 30 ημέρες.</p>
        @endif
        @if($requested && $configured && $result === null)
            <p class="iai-alert" role="alert">Δεν επιβεβαιώθηκε λήψη. Ελέγξτε τους κωδικούς, την εξουσιοδότηση και τη διαθεσιμότητα της ΑΑΔΕ.</p>
        @elseif($result !== null)
            <div class="iai-list-head">
                <p role="status">Παραστατικά που λήφθηκαν: <strong>{{ count($result['documents']) }}</strong></p>
                <a class="iai-work-secondary" href="{{ $clearRoute }}">Καθαρισμός προβολής</a>
            </div>
            @if($forClient && !$production)
                @if($importError ?? false)
                    <p class="iai-alert" role="alert">Η λήψη πέτυχε, αλλά δεν αποθηκεύτηκαν νέα παραστατικά στο InvoiceAI.</p>
                @else
                    <p role="status">Νέα στο InvoiceAI: {{ $result['imported'] ?? 0 }} · Υπήρχαν ήδη: {{ $result['existing'] ?? 0 }}
                        @if(!empty($result['cancelled'])) · Ακυρώσεις: {{ $result['cancelled'] }} @endif
                        @if(!empty($result['linked'])) · Νέες εκδόσεις που συνδέθηκαν: {{ $result['linked'] }} @endif
                        @if(!empty($result['skipped'])) · Χωρίς πλήρεις γραμμές: {{ $result['skipped'] }} @endif</p>
                @endif
                <a class="iai-work-secondary" href="{{ route('invoices.index', ['client' => $client->id]) }}">Παραστατικά πελάτη</a>
                <p>Η λήψη αποθηκεύει μόνο νέα δοκιμαστικά παραστατικά, χωρίς διπλοεγγραφή ανά MARK. Ο καθαρισμός κλείνει την προβολή, δεν διαγράφει αντίγραφα ούτε πειράζει την ΑΑΔΕ.</p>
            @else
                <p>Η προβολή είναι μόνο για ανάγνωση. Η αποθήκευση είναι διαθέσιμη μόνο στη σύνδεση πελάτη στο sandbox.</p>
            @endif
            @if($result['partial'])
                <p class="iai-alert">Η ΑΑΔΕ έχει επιπλέον δεδομένα. Προβάλλεται μόνο το πρώτο τμήμα.</p>
            @endif
            @forelse($result['documents'] as $doc)
                <details class="iai-work-panel">
                    <summary><strong>{{ in_array($doc['type'] ?? null, ['5.1', '5.2'], true) ? 'Πιστωτικό · ' : '' }}{{ $doc['number'] ?: 'Παραστατικό' }}</strong> · {{ $doc['supplier'] }} · {{ money_el($doc['gross']) }}</summary>
                    <p>MARK: {{ $doc['mark'] }} · {{ $doc['date'] }}</p>
                    @if(!empty($doc['correlated']))<p>Συσχετίζεται με MARK {{ implode(', ', $doc['correlated']) }}</p>@endif
                    @if(isset($result['links'][$doc['mark']]))
                        <p><a class="iai-work-secondary" href="{{ $result['links'][$doc['mark']] }}">{{ in_array($doc['type'] ?? null, ['5.1','5.2'], true) ? 'Άνοιγμα πιστωτικού για έλεγχο' : 'Άνοιγμα για έλεγχο και προσχέδιο χαρακτηρισμού' }}</a></p>
                    @endif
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
    @if($forClient && !$production && \App\Services\SoftoneGateway::demo((int) auth()->user()->company_id))
        <details class="iai-work-panel" style="margin-top:16px">
            <summary><strong>Επαναφορά επίδειξης</strong></summary>
            <p>Αφαιρεί μόνο τα τοπικά αντίγραφα που έφτασαν από το Sandbox για αυτόν τον πελάτη. Τα ανεβασμένα αρχεία και τα παραστατικά στην ΑΑΔΕ δεν αλλάζουν. Η επόμενη λήψη μπορεί να ξαναφέρει τα αντίγραφα.</p>
            <form method="post" action="{{ route('accounting.clients.mydata.reset-demo', ['client' => $client->id]) }}" class="iai-erp-form">
                @csrf
                <label><span><input type="checkbox" name="confirm_local_sandbox_reset" value="1" required> Επιβεβαιώνω την αφαίρεση των τοπικών αντιγράφων επίδειξης</span></label>
                @error('confirm_local_sandbox_reset')<p role="alert">{{ $message }}</p>@enderror
                <button class="iai-work-secondary" type="submit">Αφαίρεση τοπικών αντιγράφων</button>
            </form>
        </details>
    @endif
@stop
