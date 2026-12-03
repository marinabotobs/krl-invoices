@extends('workspace.layout')
@section('title', 'Μαζικό PDF τιμολογίων')
@section('workspace')
    <header class="iai-work-head">
        <div><h1>Μαζικό PDF τιμολογίων</h1><p>Πελάτης: <strong>{{ $client->name }}</strong></p></div>
        <a class="iai-work-secondary" href="{{ route('invoices.create', ['client' => $client->id]) }}">Επιστροφή στον πελάτη</a>
    </header>
    @if(!$batch)
        <section class="iai-work-panel">
            <h2>Ένα PDF, πολλά παραστατικά</h2>
            <p>Το InvoiceAI αναζητά αριθμούς παραστατικών και ενδείξεις σελίδων. Μόλις ολοκληρωθεί, μπορείς να ελέγξεις και να διορθώσεις τις προτεινόμενες ομάδες πριν χωριστεί το αρχείο.</p>
            <form method="post" action="{{ route('accounting.clients.pdf-batches.store', $client->id) }}" enctype="multipart/form-data" class="iai-erp-form">
                @csrf
                <label>Ενιαίο αρχείο PDF (έως 40 MB και 200 σελίδες)
                    <input type="file" name="pdf" accept="application/pdf,.pdf" required>
                </label>
                @error('pdf') <p role="alert">{{ $message }}</p> @enderror
                <button class="iai-work-primary" type="submit">Έναρξη στο παρασκήνιο</button>
            </form>
            @if($batches->isNotEmpty())
                <h3>Πρόσφατες παρτίδες</h3>
                <ul>
                    @foreach($batches as $item)
                        <li><a href="{{ route('accounting.clients.pdf-batches.show', [$client->id,$item->id]) }}">Παρτίδα {{ date_el($item->created_at, true) }}</a>
                            @if($item->pages) · {{ $item->pages }} σελίδες @endif</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @else
        @php
            $pending = in_array($batch->state,['queued','scanning','split_queued','splitting'],true);
            $stageUrl = route('accounting.clients.pdf-batches.status', [$client->id,$batch->id]);
            $ranges = collect($batch->ranges ?? [])->map(fn($pair) => $pair[0] === $pair[1] ? $pair[0] : $pair[0].'–'.$pair[1])->implode(', ');
        @endphp
        <p><a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.index', [$client->id]) }}">Όλες οι παρτίδες αυτού του πελάτη</a></p>
        <section class="iai-work-panel" style="margin-top:12px">
            @if($pending)
                <h2>Εργασία στο παρασκήνιο</h2>
                <p data-pdf-progress role="status">{{ $batch->state === 'scanning' ? 'Εντοπισμός ορίων σελίδας' : 'Σε ουρά ή σε επεξεργασία' }}.</p>
                <p>Μπορείς να φύγεις από τη σελίδα και να επιστρέψεις από τις πρόσφατες παρτίδες.</p>
                <noscript><a href="{{ url()->current() }}">Ανανέωση κατάστασης</a></noscript>
            @elseif($batch->state === 'review')
                <h2>{{ count($batch->ranges) }} προτεινόμενα παραστατικά · {{ $batch->pages }} σελίδες</h2>
                <p>Έλεγξε τις ομάδες σελίδων στο πρωτότυπο. Κάθε ομάδα θα γίνει ξεχωριστό PDF.</p>
                @if($batch->review_pages)
                    <p class="iai-alert">Έλεγξε ειδικά πριν από τις σελίδες: {{ implode(', ', $batch->review_pages) }}.</p>
                @endif
                <a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id]) }}">Λήψη πρωτοτύπου</a>
                <form method="post" action="{{ route('accounting.clients.pdf-batches.confirm', [$client->id,$batch->id]) }}" class="iai-erp-form">
                    @csrf
                    <label>Ομάδες σελίδων με τη σειρά
                        <textarea name="ranges" rows="3" maxlength="2000" required>{{ old('ranges',$ranges) }}</textarea>
                    </label>
                    @error('ranges') <p role="alert">{{ $message }}</p> @enderror
                    <label><span><input type="checkbox" name="confirm_ranges" value="1" required> Έλεγξα τον χωρισμό</span></label>
                    <button class="iai-work-primary" type="submit">Δημιουργία χωριστών PDF</button>
                </form>
            @elseif($batch->state === 'ready')
                <h2>Έτοιμα {{ count($batch->ranges) }} χωριστά PDF</h2>
                <p>Δεν δημιουργήθηκαν λογιστικές εγγραφές. Τα αρχεία είναι διαθέσιμα για έλεγχο και για τη συνηθισμένη ανάλυση τιμολογίου.</p>
                <ol>
                    @foreach($batch->ranges as $pair)
                        <li><a href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id,$loop->iteration]) }}">Λήψη PDF {{ $loop->iteration }}</a>
                            · {{ $pair[0] === $pair[1] ? 'Σελίδα '.$pair[0] : 'Σελίδες '.$pair[0].'–'.$pair[1] }}</li>
                    @endforeach
                </ol>
            @else
                <h2>Δεν ολοκληρώθηκε ο χωρισμός</h2>
                <p>Βεβαιώσου ότι το PDF ανοίγει χωρίς κωδικό και έχει έως 200 σελίδες. Μπορείς να κατεβάσεις το αρχικό και να ξεκινήσεις νέα παρτίδα.</p>
                <a class="iai-work-secondary" href="{{ route('accounting.clients.pdf-batches.download', [$client->id,$batch->id]) }}">Λήψη πρωτοτύπου</a>
            @endif
            @unless($pending)
                <details style="margin-top:16px"><summary>Αφαίρεση παρτίδας</summary>
                    <form method="post" action="{{ route('accounting.clients.pdf-batches.destroy', [$client->id,$batch->id]) }}" class="iai-erp-form">
                        @csrf @method('DELETE')
                        <label><span><input type="checkbox" name="delete_pdf_batch" value="1" required> Διαγραφή του αρχείου και των χωριστών PDF από την παρτίδα</span></label>
                        <button class="iai-work-secondary" type="submit">Αφαίρεση</button>
                    </form>
                </details>
            @endunless
        </section>
        @if($pending)
            <script>
                const marker = document.querySelector('[data-pdf-progress]');
                const statusUrl = @json($stageUrl);
                async function batchProgress() {
                    try {
                        const res = await fetch(statusUrl, {credentials: 'same-origin', headers:{Accept:'application/json'}, cache:'no-store'});
                        if (res.ok) {
                            const info = await res.json();
                            if (['review','ready','failed'].includes(info.state)) { window.location.reload(); return; }
                            if (info.pages && info.state === 'scanning') marker.textContent = 'Ελέγχθηκαν '+info.processed+' από '+info.pages+' σελίδες.';
                        }
                    } catch {}
                    window.setTimeout(batchProgress, 3000);
                }
                window.setTimeout(batchProgress, 1200);
            </script>
        @endif
    @endif
@stop
