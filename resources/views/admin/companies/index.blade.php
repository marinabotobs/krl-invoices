@extends('workspace.layout')
@section('title', 'Διαχείριση εταιρειών')
@section('css')
    <link rel="stylesheet" href="{{ asset('css/invoiceai-admin-directory.css') }}?v={{ @filemtime(public_path('css/invoiceai-admin-directory.css')) ?: '1' }}">
@endsection
@section('workspace')
    <div data-invoiceai-admin>
        <script type="application/json">{!! json_encode([
            'view' => 'companies', 'index' => route('admin.companies.index'), 'search' => $search,
            'page' => ['total' => $companies->total(), 'number' => $companies->currentPage(), 'last' => $companies->lastPage(), 'previous' => $companies->previousPageUrl(), 'next' => $companies->nextPageUrl()],
            'links' => ['overview' => route('admin.dashboard'), 'create' => route('admin.companies.create'), 'wizard' => route('admin.companies.wizard.step1')],
            'rows' => $companies->map(fn ($company) => [
                'id' => $company->id, 'name' => $company->name, 'email' => $company->email, 'slug' => $company->slug,
                'active' => $company->is_active, 'type' => $company->workspace_type,
                'userCount' => $company->users_count, 'invoiceCount' => $company->invoices_count, 'date' => date_el($company->created_at),
                'show' => route('admin.companies.show', $company), 'edit' => route('admin.companies.edit', $company),
                'users' => route('admin.users.index', ['company_id' => $company->id]),
            ])->all(),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
    <article class="iai-directory">
        <header class="iai-directory-heading">
            <div>
                <h1>Εταιρείες</h1>
                <p>Δες τις εταιρείες του InvoiceAI και διαχειρίσου τους χώρους εργασίας τους.</p>
            </div>
            <div class="iai-directory-tools">
                <a class="iai-work-secondary" href="{{ route('admin.companies.create') }}">Γρήγορη δημιουργία</a>
                <a class="iai-work-primary" href="{{ route('admin.companies.wizard.step1') }}">Δημιουργία με οδηγό</a>
            </div>
        </header>

        <section class="iai-directory-panel" aria-labelledby="admin-companies-list">
            <header class="iai-directory-panel-head"><h2 id="admin-companies-list">Κατάλογος εταιρειών</h2><span>{{ number_el($companies->total()) }} {{ $companies->total() === 1 ? 'εταιρεία' : 'εταιρείες' }}</span></header>
            <form method="get" action="{{ route('admin.companies.index') }}" class="iai-directory-filters iai-admin-company-filters" role="search">
                <label>Αναζήτηση εταιρείας<input name="search" type="search" value="{{ $search }}" maxlength="160" placeholder="Επωνυμία, email ή ΑΦΜ"></label>
                <div class="iai-directory-filter-actions"><button class="iai-work-primary" type="submit">Αναζήτηση</button>
                    @if($search)<a href="{{ route('admin.companies.index') }}">Καθαρισμός</a>@endif
                </div>
            </form>
            @if($companies->isNotEmpty())
                <table class="iai-directory-table" role="table" aria-labelledby="admin-companies-list">
                    <thead role="rowgroup">
                        <tr role="row"><th scope="col" role="columnheader">Εταιρεία</th><th scope="col" role="columnheader">Χρήστες</th><th scope="col" role="columnheader">Τιμολόγια</th><th scope="col" role="columnheader">Κατάσταση</th><th scope="col" role="columnheader">Δημιουργία</th><th scope="col" role="columnheader">Ενέργειες</th></tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach($companies as $company)
                            <tr role="row">
                                <th scope="row" role="rowheader">
                                    <a class="iai-directory-name" href="{{ route('admin.companies.show', $company) }}">{{ $company->name }}</a>
                                    @if($company->email)<span class="iai-directory-meta">{{ $company->email }}</span>@endif
                                    @if($company->slug)<span class="iai-directory-meta">{{ $company->slug }}</span>@endif
                                </th>
                                <td role="cell"><span class="iai-directory-mobile" aria-hidden="true">Χρήστες</span><a class="iai-directory-count" href="{{ route('admin.users.index', ['company_id' => $company->id]) }}" aria-label="Χρήστες: {{ $company->name }}">{{ number_el($company->users_count) }}</a></td>
                                <td role="cell"><span class="iai-directory-mobile" aria-hidden="true">Τιμολόγια</span><span class="iai-directory-numeric">{{ number_el($company->invoices_count) }}</span></td>
                                <td role="cell"><span class="iai-directory-mobile" aria-hidden="true">Κατάσταση</span><span @class(['iai-directory-chip', 'iai-directory-chip--active' => $company->is_active])>{{ $company->is_active ? 'Ενεργή' : 'Ανενεργή' }}</span></td>
                                <td role="cell"><span class="iai-directory-mobile" aria-hidden="true">Δημιουργία</span><span class="iai-directory-numeric">{{ date_el($company->created_at) }}</span></td>
                                <td role="cell" class="iai-directory-actions"><a class="iai-work-secondary" aria-label="Επεξεργασία: {{ $company->name }}" href="{{ route('admin.companies.edit', $company) }}">Επεξεργασία</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @include('admin.partials.directory-pagination', ['records' => $companies, 'label' => 'Σελίδες εταιρειών'])
            @else
                <div class="iai-directory-empty">@include('partials.obs-icon', ['name' => 'building']) <strong>Δεν βρέθηκαν εταιρείες.</strong></div>
            @endif
        </section>
    </article>
    </div>
@endsection
