@extends('workspace.layout')
@section('title', 'Διαχείριση χρηστών')
@section('css')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-admin-directory.css') }}?v={{ @filemtime(public_path('css/invoiceai-admin-directory.css')) ?: '1' }}">
@endsection
@section('workspace')
    @php
        $users->withQueryString();
        $roles = ['owner' => 'Ιδιοκτήτης', 'admin' => 'Διαχειριστής', 'member' => 'Μέλος'];
        $hasFilters = request()->anyFilled(['search', 'company_id', 'role', 'is_super_admin']);
    @endphp
    <div data-invoiceai-admin>
        <script type="application/json">{!! json_encode([
            'view' => 'users', 'index' => route('admin.users.index'), 'token' => csrf_token(), 'filters' => $filters,
            'page' => ['total' => $users->total(), 'number' => $users->currentPage(), 'last' => $users->lastPage(), 'previous' => $users->previousPageUrl(), 'next' => $users->nextPageUrl()],
            'links' => ['overview' => route('admin.dashboard')],
            'companies' => $companies->map(fn ($company) => ['id' => $company->id, 'name' => $company->name])->all(),
            'rows' => $users->map(fn ($user) => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'super' => $user->is_super_admin,
                'role' => $roles[$user->role] ?? $user->role, 'date' => date_el($user->created_at),
                'companyName' => $user->company?->name, 'company' => $user->company ? route('admin.companies.show', $user->company) : null,
                'edit' => route('admin.users.edit', $user),
                'impersonate' => $user->id !== auth()->id() && !$user->is_super_admin ? route('admin.users.impersonate', $user) : null,
            ])->all(),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
    <article class="iai-directory">
        <header class="iai-directory-heading">
            <div><h1>Χρήστες</h1><p>Βρες λογαριασμούς ανά εταιρεία, ρόλο ή δικαιώματα.</p></div>
        </header>

        <section class="iai-directory-panel" aria-labelledby="admin-users-list">
            <header class="iai-directory-panel-head"><h2 id="admin-users-list">Κατάλογος χρηστών</h2><span>{{ number_el($users->total()) }} {{ $users->total() === 1 ? 'χρήστης' : 'χρήστες' }}</span></header>
            <form action="{{ route('admin.users.index') }}" method="GET" role="search" aria-label="Φίλτρα χρηστών" class="iai-directory-filters">
                <label>Αναζήτηση
                    <input type="search" name="search" maxlength="160" placeholder="Όνομα ή email" value="{{ request('search') }}">
                </label>
                <label>Εταιρεία
                    <select name="company_id">
                        <option value="">Όλες οι εταιρείες</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" @selected(request('company_id') == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Ρόλος
                    <select name="role">
                        <option value="">Όλοι οι ρόλοι</option>
                        @foreach($roles as $value => $label)
                            <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Super Admin
                    <select name="is_super_admin">
                        <option value="">Όλοι</option>
                        <option value="1" @selected(request('is_super_admin') === '1')>Ναι</option>
                        <option value="0" @selected(request('is_super_admin') === '0')>Όχι</option>
                    </select>
                </label>
                <div class="iai-directory-filter-actions">
                    <button class="iai-work-primary" type="submit">Φιλτράρισμα</button>
                    @if($hasFilters)<a href="{{ route('admin.users.index') }}">Καθαρισμός</a>@endif
                </div>
            </form>
            @if($users->isNotEmpty())
                <table class="iai-directory-table" role="table" aria-labelledby="admin-users-list">
                    <thead role="rowgroup">
                        <tr role="row"><th scope="col" role="columnheader">Χρήστης</th><th scope="col" role="columnheader">Εταιρεία</th><th scope="col" role="columnheader">Ρόλος</th><th scope="col" role="columnheader">Δημιουργία</th><th scope="col" role="columnheader">Ενέργειες</th></tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach($users as $user)
                            <tr role="row">
                                <th scope="row" role="rowheader">
                                    <strong class="iai-directory-name">{{ $user->name }}</strong>
                                    <span class="iai-directory-meta">{{ $user->email }}</span>
                                </th>
                                <td role="cell">
                                    <span class="iai-directory-mobile" aria-hidden="true">Εταιρεία</span>
                                    @if($user->company)<a href="{{ route('admin.companies.show', $user->company) }}">{{ $user->company->name }}</a>@else<span class="iai-directory-muted">Χωρίς εταιρεία</span>@endif
                                </td>
                                <td role="cell">
                                    <span class="iai-directory-mobile" aria-hidden="true">Ρόλος</span>
                                    <div class="iai-directory-chips">
                                        <span class="iai-directory-chip">{{ $roles[$user->role] ?? $user->role }}</span>
                                        @if($user->is_super_admin)<span class="iai-directory-chip iai-directory-chip--privilege">Super Admin</span>@endif
                                    </div>
                                </td>
                                <td role="cell"><span class="iai-directory-mobile" aria-hidden="true">Δημιουργία</span><span class="iai-directory-numeric">{{ date_el($user->created_at) }}</span></td>
                                <td role="cell" class="iai-directory-actions">
                                    <a class="iai-work-secondary" href="{{ route('admin.users.edit', $user) }}" aria-label="Επεξεργασία: {{ $user->name }}">Επεξεργασία</a>
                                    @if($user->id !== auth()->id() && !$user->is_super_admin)
                                        <details class="iai-directory-alternate">
                                            <summary>Σύνδεση ως χρήστης</summary>
                                            <form action="{{ route('admin.users.impersonate', $user) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="iai-work-secondary" aria-label="Συνέχεια ως {{ $user->name }}">Συνέχεια</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @include('admin.partials.directory-pagination', ['records' => $users, 'label' => 'Σελίδες χρηστών'])
            @else
                <div class="iai-directory-empty">
                    @include('partials.obs-icon', ['name' => 'user'])
                    <strong>{{ $hasFilters ? 'Δεν βρέθηκαν χρήστες με αυτά τα φίλτρα.' : 'Δεν βρέθηκαν χρήστες.' }}</strong>
                </div>
            @endif
        </section>
    </article>
    </div>
@endsection
