@extends('workspace.layout')
@section('title', 'Ρυθμίσεις SoftOne')
@section('workspace')
    <header class="iai-work-head">
        <div>
            <h1>SoftOne</h1>
            <p>Ρύθμιση Soft1 Web Services για εισερχόμενα τιμολόγια αγορών (PURDOC).</p>
        </div>
    </header>
    @if($demo)
        <p class="iai-alert iai-alert--ok">Δοκιμαστική εταιρεία: όλες οι αποστολές είναι προσομοίωση, χωρίς σύνδεση στο SoftOne.</p>
    @elseif(!$hasEndpoint)
        <p class="iai-alert">Δεν έχει οριστεί εγκεκριμένο URL SoftOne στον διακομιστή.</p>
    @elseif(!$writes)
        <p class="iai-review-note">Ο έλεγχος σύνδεσης είναι διαθέσιμος, αλλά οι πραγματικές αποστολές είναι κλειστές από τον διαχειριστή του InvoiceAI.</p>
    @endif
    @if($errors->any())
        <p class="iai-alert" role="alert">Ελέγξτε τα στοιχεία που επισημαίνονται.</p>
    @endif
    <div class="iai-upload-layout">
        <form class="iai-work-panel iai-erp-form" method="post" action="{{ route('company.softone.update') }}">
            @csrf @method('PUT')
            <h2>Στοιχεία σύνδεσης</h2>
            <label for="softone-approved-url">URL Web Services</label>
            <input id="softone-approved-url" type="text" readonly
                value="{{ $demo ? 'https://demo-softone.example.invalid/s1services' : ($endpoint ?? '') }}"
                placeholder="https://tenant.oncloud.gr/s1services" aria-describedby="softone-url-note">
            <p id="softone-url-note" class="iai-review-note">{{ $demo
                ? 'Ενδεικτικό URL προσομοίωσης. Δεν χρησιμοποιείται για κλήσεις.'
                : 'Το URL εγκρίνεται στον διακομιστή του InvoiceAI. Δεν αλλάζει από αυτή τη φόρμα.' }}</p>
            <fieldset @disabled(!$hasEndpoint && !$demo)>
            @unless($demo)
                <label>Χρήστης Web Services
                    <input name="username" autocomplete="username" required value="{{ old('username', $username ?? '') }}">
                    @error('username')<small>{{ $message }}</small>@enderror
                </label>
                <label>Κωδικός Web Services
                    <input name="password" type="password" autocomplete="new-password" @required(!$hasPassword) placeholder="{{ $hasPassword ? 'Αποθηκευμένος κωδικός' : '' }}">
                    @error('password')<small>{{ $message }}</small>@enderror
                </label>
            @endunless
            <h3>Εταιρεία και δικαιώματα Web Account</h3>
            <div class="iai-erp-grid">
                @foreach(['app_id' => 'AppID', 'erp_company' => 'Εταιρεία (ID)', 'branch' => 'Υποκατάστημα (ID)', 'module' => 'Module (ID)', 'ref_id' => 'Web account RefID'] as $name => $label)
                    <label>{{ $label }}
                        <input type="number" step="1" min="{{ in_array($name,['branch','module','ref_id'],true) ? 0 : 1 }}" max="2147483647" name="{{ $name }}" value="{{ old($name, $options[$name] ?? '') }}" @required($name !== 'warehouse')>
                        @error($name)<small>{{ $message }}</small>@enderror
                    </label>
                @endforeach
            </div>
            <h3>Παραστατικό αγορών</h3>
            <div class="iai-erp-grid">
                @foreach(['series' => 'Σειρά αγορών (SERIES)', 'warehouse' => 'Αποθήκη (ID)', 'currency_id' => 'Νόμισμα EUR (ID)'] as $name => $label)
                    <label>{{ $label }}
                        <input type="number" step="1" min="1" max="2147483647" name="{{ $name }}" value="{{ old($name, $options[$name] ?? '') }}" @required($name !== 'warehouse')>
                        @error($name)<small>{{ $message }}</small>@enderror
                    </label>
                @endforeach
                <label>Φόρμα αγορών (FORM, προαιρετικό)
                    <input type="text" name="purchase_form" maxlength="100" value="{{ old('purchase_form', $options['purchase_form'] ?? '') }}" placeholder="Προεπιλογή SoftOne">
                    @error('purchase_form')<small>{{ $message }}</small>@enderror
                </label>
                <label>Πεδίο ποσότητας
                    <select name="purchase_quantity_field" aria-describedby="softone-quantity-note">
                        <option value="QTY" @selected(old('purchase_quantity_field', $options['purchase_quantity_field'] ?? 'QTY') === 'QTY')>QTY</option>
                        <option value="QTY1" @selected(old('purchase_quantity_field', $options['purchase_quantity_field'] ?? 'QTY') === 'QTY1')>QTY1</option>
                    </select>
                    @error('purchase_quantity_field')<small>{{ $message }}</small>@enderror
                </label>
            </div>
            <p class="iai-review-note">{{ $demo ? 'Οι σειρές και οι κωδικοί εδώ είναι συνθετικοί.' : 'Χρησιμοποίησε τη σειρά αγορών και τη φόρμα της δικής σου εγκατάστασης. Δεν είναι κοινές για όλους.' }} Η αποθήκη απαιτείται μόνο όταν στέλνονται είδη.</p>
            <p id="softone-quantity-note" class="iai-review-note">Για πραγματική σύνδεση, επιβεβαίωσε το πεδίο ποσότητας στη φόρμα αγορών της εγκατάστασής σου.</p>
            <div class="iai-erp-check">
                <input type="hidden" name="enabled" value="0">
                <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $enabled))> Ενεργοποίηση SoftOne για την εταιρεία</label>
            </div>
            <button type="submit" class="iai-work-primary">Αποθήκευση</button>
            </fieldset>
        </form>
        <aside class="iai-work-panel iai-upload-help">
            <h2>Κατάσταση σύνδεσης</h2>
            <p>{{ $demo ? ($enabled ? 'Προσομοίωση ενεργή' : 'Προσομοίωση ανενεργή') : ($verified ? 'Η σύνδεση έχει επιβεβαιωθεί' : 'Εκκρεμεί έλεγχος σύνδεσης') }}</p>
            <form method="post" action="{{ route('company.softone.test') }}" class="iai-erp-test">
                @csrf
                <button type="submit" class="iai-work-primary" @disabled(!$enabled || (!$hasEndpoint && !$demo))>Έλεγχος σύνδεσης</button>
            </form>
            <p>Ο έλεγχος σύνδεσης δεν καταχωρεί τιμολόγιο. Για αποστολή, ο διαχειριστής επιβεβαιώνει προμηθευτή και κωδικούς γραμμών.</p>
            <h3>Πριν την καταχώριση</h3>
            <p>Το InvoiceAI συγκρίνει ΑΦΜ προμηθευτή, καθαρή αξία, ΦΠΑ και σύνολο. Αν υπάρξει αβέβαιη απάντηση, δεν ξαναστέλνει αυτόματα το παραστατικό.</p>
            <a href="https://www.softone.gr/ws/" target="_blank" rel="noopener noreferrer">Επίσημη τεκμηρίωση Soft1</a>
        </aside>
    </div>
@stop
