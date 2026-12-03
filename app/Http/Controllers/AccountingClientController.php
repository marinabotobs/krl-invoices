<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountingClientController extends Controller
{
    public function index()
    {
        $company = $this->company();

        return view('workspace.accounting-clients', [
            'clients' => $company->accountingClients()->withCount('invoices')->orderBy('name')->paginate(24),
            'clientCount' => $company->accountingClients()->count(),
            'companyName' => $company->name,
            'canAdd' => auth()->user()->isAdmin(),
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
