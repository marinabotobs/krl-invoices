@php
    $user = auth()->user();
    $routeName = request()->route()?->getName();
    $groups = [
        ['name' => 'Τιμολόγια', 'items' => [
            ...(current_company()?->isAccountingOffice() ? [['accounting.clients.index', 'Πελάτες γραφείου', 'building', ['accounting.clients.*']]] : [['dashboard', 'Επισκόπηση', 'home', ['dashboard']]]),
            ['invoices.index', 'Όλα τα τιμολόγια', 'file', ['invoices.index', 'invoices.show']],
            ['invoices.create', 'Μεταφόρτωση', 'upload', ['invoices.create']],
        ]],
        ['name' => 'Διασυνδέσεις', 'items' => [
            ['api.documentation', 'Τεκμηρίωση API', 'code', ['api.documentation']],
            ['api.tokens.index', 'API tokens', 'key', ['api.tokens.*']],
            ...($user->company_id && $user->isAdmin() ? [['company.softone', 'SoftOne', 'db', ['company.softone*']]] : []),
        ]],
        ['name' => 'Συνδρομή', 'items' => [
            ['billing.index', 'Χρεώσεις & χρήση', 'card', ['billing.index', 'billing.invoices']],
            ['billing.plans', 'Πακέτα', 'layers', ['billing.plans']],
        ]],
        ['name' => 'Λογαριασμός', 'items' => [
            ...($user->company_id ? [['company.settings', 'Ρυθμίσεις εταιρείας', 'building', ['company.settings*']], ['company.whatsapp', 'WhatsApp', 'message', ['company.whatsapp*']]] : []),
            ['profile.edit', 'Προφίλ', 'user', ['profile.edit']],
        ]],
    ];
    if ($user->is_super_admin) {
        $groups[] = ['name'=>'Διαχείριση', 'items'=>[
            ['admin.dashboard', 'Επισκόπηση διαχείρισης', 'home', ['admin.dashboard']],
            ['admin.companies.index', 'Εταιρείες', 'building', ['admin.companies.*']],
            ['admin.users.index', 'Χρήστες', 'user', ['admin.users.*']],
            ['admin.stripe.setup', 'Ρυθμίσεις Stripe', 'card', ['admin.stripe.*']],
        ]];
    }
    $groups = array_map(fn ($group) => ['name' => $group['name'], 'items' => array_map(
        fn ($item) => ['url' => route($item[0]), 'label' => $item[1], 'icon' => $item[2],
            'current' => request()->routeIs(...$item[3])],
        $group['items']
    )], $groups);
    $menu = ['groups' => $groups, 'name' => $user->name,
        'logout' => route('logout'), 'token' => csrf_token()];
@endphp
<div data-invoiceai-navigation>
    <script type="application/json">{!! json_encode($menu, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
    <div class="iai-nav-body">
        <nav aria-label="Χώρος εργασίας">
            @foreach($groups as $group)
                <section><h2>{{ $group['name'] }}</h2>
                    @foreach($group['items'] as $item)
                        <a href="{{ $item['url'] }}" @if($item['current']) aria-current="page" @endif>{{ $item['label'] }}</a>
                    @endforeach
                </section>
            @endforeach
        </nav>
        <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Αποσύνδεση</button></form>
    </div>
</div>
