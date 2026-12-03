<?php

namespace App\Http\Controllers;

use App\Models\Invoice;

class InvoiceWorkspaceController extends Controller
{
    public function __invoke()
    {
        if (! is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot'))) {
            return view('dashboard');
        }

        $company = current_company();
        $trial = $company?->governingTrial();
        $startOfMonth = now('Europe/Athens')->startOfMonth()->utc();
        $startOfNextMonth = now('Europe/Athens')->addMonthNoOverflow()->startOfMonth()->utc();
        $invoices = Invoice::query()
            ->orderByDesc('id')
            ->limit(8)
            ->get(['id', 'issuer_name', 'invoice_number', 'invoice_date', 'grand_total', 'currency']);

        return view('workspace.index', [
            'workspace' => [
                'company' => $company?->name,
                'count' => Invoice::count(),
                'month' => Invoice::where('created_at', '>=', $startOfMonth)
                    ->where('created_at', '<', $startOfNextMonth)->count(),
                'usage' => $trial
                    ? ['label' => 'Δωρεάν δοκιμή', 'used' => $trial->invoices_used, 'limit' => $trial->invoice_limit]
                    : ($company?->currentPlan()
                        ? ['label' => 'Μηνιαία χρήση', 'used' => $company->invoicesUsedThisMonth(), 'limit' => $company->invoiceLimit()]
                        : null),
                'invoices' => $invoices->map(fn (Invoice $invoice) => [
                    'url' => route('invoices.show', $invoice),
                    'number' => $invoice->invoice_number,
                    'issuer' => $invoice->issuer_name,
                    'date' => $invoice->invoice_date?->format('d/m/Y'),
                    'total' => $invoice->currency ? money_el($invoice->grand_total, $invoice->currency) : number_el($invoice->grand_total, 2),
                ])->all(),
                'urls' => ['upload' => route('invoices.create'), 'index' => route('invoices.index'), 'demo' => route('demo')],
            ],
        ]);
    }
}
