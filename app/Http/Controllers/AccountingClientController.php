<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountingClientController extends Controller
{
    public function index(Request $request)
    {
        $company = $this->company();

        $query = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $clients = $company->accountingClients()->withCount('invoices')
            ->when($query !== '', fn ($builder) => $builder->where(
                fn ($filter) => $filter->whereLike('name', '%'.$query.'%')->orWhereLike('vat_number', '%'.$query.'%')
            ))->orderBy('name')->orderBy('id')->paginate(24)->withQueryString();

        return view('workspace.accounting-clients', [
            'clients' => $clients,
            'clientCount' => $company->accountingClients()->count(),
            'companyName' => $company->name,
            'canAdd' => auth()->user()->isAdmin(),
            'query' => $query,
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company();
        abort_unless($request->user()->isAdmin(), 403);
        $values = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'vat_number' => ['nullable', 'regex:/\A[0-9]{9}\z/D',
                Rule::unique('accounting_clients', 'vat_number')->where('company_id', $company->id)],
        ], [
            'name.required' => 'Συμπλήρωσε την επωνυμία του πελάτη.',
            'vat_number.regex' => 'Το ΑΦΜ πρέπει να έχει 9 ψηφία.',
            'vat_number.unique' => 'Υπάρχει ήδη πελάτης του γραφείου με αυτό το ΑΦΜ.',
        ]);
        $company->accountingClients()->create($values);

        return redirect()->route('accounting.clients.index')->with('success', 'Ο πελάτης προστέθηκε.');
    }

    private function company(): Company
    {
        $company = current_company();
        abort_unless($company?->isAccountingOffice() && (int) auth()->user()->company_id === (int) $company->id, 404);

        return $company;
    }
}
