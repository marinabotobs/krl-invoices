<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\SoftoneGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $clientCount = $company->accountingClients()->count();
        $clientLimit = $company->accountingClientLimit();

        $unlimitedPreviewUploads = SoftoneGateway::unlimitedPreviewUploads($request->user(), $company->id);
        $manualInvoiceContract = $company->hasManualInvoiceContract();
        $invoiceLimit = ! $unlimitedPreviewUploads && $company->hasInvoiceEntitlement() ? $company->invoiceLimit() : null;
        $now = now();
        $invoiceUsed = $invoiceLimit === null ? null : (int) $company->invoiceUsages()
            ->where('year', $now->year)->where('month', $now->month)->value('count');

        return view('workspace.accounting-clients', [
            'clients' => $clients,
            'clientCount' => $clientCount,
            'clientLimit' => $clientLimit,
            'clientSlotsRemaining' => $clientLimit !== null ? max(0, $clientLimit - $clientCount) : null,
            'clientLimitReached' => $clientLimit !== null && $clientCount >= $clientLimit,
            'invoiceLimit' => $invoiceLimit,
            'invoiceUsed' => $invoiceUsed,
            'unlimitedPreviewUploads' => $unlimitedPreviewUploads,
            'manualInvoiceContract' => $manualInvoiceContract,
            'companyName' => $company->name,
            'canAdd' => auth()->user()->isAdmin(),
            'query' => $query,
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company();
        abort_unless($request->user()->isAdmin(), 403);
        $result = DB::transaction(function () use ($request, $company) {
            // Serialize additions for this office, and check its current configuration under the same lock.
            $lockedCompany = Company::query()->lockForUpdate()->findOrFail($company->id);
            abort_unless($lockedCompany->isAccountingOffice(), 404);
            $limit = $lockedCompany->accountingClientLimit();
            if ($limit !== null && $lockedCompany->accountingClients()->count() >= $limit) {
                return $limit;
            }

            $values = $request->validate([
                'name' => 'required|string|max:180',
                'vat_number' => ['nullable', 'regex:/\A[0-9]{9}\z/D',
                    Rule::unique('accounting_clients', 'vat_number')->where('company_id', $lockedCompany->id)],
            ], [
                'name.required' => 'Συμπλήρωσε την επωνυμία του πελάτη.',
                'vat_number.regex' => 'Το ΑΦΜ πρέπει να έχει 9 ψηφία.',
                'vat_number.unique' => 'Υπάρχει ήδη πελάτης του γραφείου με αυτό το ΑΦΜ.',
            ]);
            $lockedCompany->accountingClients()->create($values);

            return null;
        }, 3);
        if ($result !== null) {
            return redirect()->route('accounting.clients.index')
                ->with('error', 'Συμπληρώθηκε το όριο πελατών του γραφείου ('.number_el($result).'). Δεν προστέθηκε νέος πελάτης.');
        }

        return redirect()->route('accounting.clients.index')->with('success', 'Ο πελάτης προστέθηκε.');
    }

    private function company(): Company
    {
        $company = current_company();
        abort_unless($company?->isAccountingOffice() && (int) auth()->user()->company_id === (int) $company->id, 404);

        return $company;
    }
}
