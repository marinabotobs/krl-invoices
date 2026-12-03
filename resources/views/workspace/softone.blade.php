@extends('workspace.layout')
@section('title', 'Ρυθμίσεις SoftOne')
@section('workspace')
    <header class="iai-work-head">
        <div><span class="iai-eyecap">WORKSPACE / INTEGRATIONS</span>
            <h1>SoftOne</h1>
            <p>Διασύνδεση για καταχώρηση τιμολογίων αγορών.</p>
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
            <div class="iai-erp-grid">
                @foreach(['app_id' => 'AppID', 'erp_company' => 'Εταιρεία (ID)', 'branch' => 'Υποκατάστημα (ID)', 'module' => 'Module (ID)', 'ref_id' => 'Web account RefID', 'series' => 'Σειρά αγορών (ID)', 'warehouse' => 'Αποθήκη ειδών (ID)', 'currency_id' => 'Νόμισμα EUR (ID)'] as $name => $label)
                    <label>{{ $label }}
                        <input type="number" step="1" min="{{ in_array($name,['branch','module','ref_id'],true) ? 0 : 1 }}" max="2147483647" name="{{ $name }}" value="{{ old($name, $options[$name] ?? '') }}" @required($name !== 'warehouse')>
                        @error($name)<small>{{ $message }}</small>@enderror
                    </label>
                @endforeach
            </div>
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
            <p>Ο έλεγχος σύνδεσης δεν καταχωρεί τιμολόγιο. Ο διαχειριστής επιβεβαιώνει τον προμηθευτή και κάθε γραμμή πριν την αποστολή.</p>
        </aside>
    </div>
@stop
