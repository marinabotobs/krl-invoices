<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\SoftoneTransmission;
use App\Services\InvoiceListStatus;
use App\Services\SoftoneGateway;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InvoiceCsvExportController extends Controller
{
    private const PROCESSING = [
        'order' => 'Επιβεβαίωση παραγγελίας',
        'review' => 'Χρειάζεται έλεγχο',
        'uploaded' => 'Ανέβηκε',
        'analyzed' => 'Αναλύθηκε',
    ];

    private const ERP = [
        'simulation' => 'Προσομοίωση SoftOne',
        'sent' => 'Καταχωρήθηκε στο SoftOne',
        'erp-pending' => 'Αποστολή χωρίς επιβεβαίωση',
        'simulation-pending' => 'Εκκρεμεί προσομοίωση',
    ];

    public function __invoke(Request $request): StreamedResponse
    {
        $company = current_company();
        $user = $request->user();
        $companyId = (int) $user?->company_id;
        // An unscoped super-admin may view aggregate counts but cannot export other companies.
        abort_unless($companyId > 0 && (int) $company?->id === $companyId, 403);

        $query = Invoice::query()->where('invoices.company_id', $companyId)
            ->with(['lineItems', 'discounts', 'otherCharges']);
        $office = $company->isAccountingOffice();

        if ($request->query->has('client')) {
            $id = $request->query('client');
            abort_unless($office && is_string($id) && ctype_digit($id), 404);
            $client = $company->accountingClients()->findOrFail((int) $id);
            $query->where('accounting_client_id', $client->id);
        }

        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        if ($search !== '') {
            $query->where(fn ($builder) => $builder->whereLike('invoice_number', '%'.$search.'%')
                ->orWhereLike('issuer_name', '%'.$search.'%'));
        }

        $showErp = $user->isAdmin();
        $simulated = SoftoneGateway::demo($companyId);

        return response()->streamDownload(function () use ($query, $company, $companyId, $office, $showErp, $simulated): void {
            $output = fopen('php://output', 'wb');
            try {
                fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM for Greek in spreadsheet apps.
                $this->row($output, [
                    'Αριθμός παραστατικού', 'Εκδότης', ...($office ? ['Πελάτης γραφείου'] : []),
                    'Ημερομηνία παραστατικού', 'Ανέβηκε (ώρα Ελλάδας)',
                    'Κατάσταση επεξεργασίας', 'Κατάσταση SoftOne', 'Ποσό', 'Τύπος ποσού',
                ]);

                // Keyset batches preserve the invoice directory's newest-first order.
                $query->chunkByIdDesc(200, function ($invoices) use ($output, $company, $companyId, $office, $showErp, $simulated): void {
                    $transmissions = $showErp ? SoftoneTransmission::query()
                        ->where('company_id', $companyId)->whereIn('invoice_id', $invoices->modelKeys())
                        ->where('simulated', $simulated)->orderBy('id')->get()->keyBy('invoice_id') : collect();
                    $clients = $office ? $company->accountingClients()
                        ->whereIn('id', $invoices->pluck('accounting_client_id')->filter()->unique()->values())
                        ->pluck('name', 'id') : collect();

                    foreach ($invoices as $invoice) {
                        $status = InvoiceListStatus::forInvoice($invoice, $transmissions->get($invoice->id));
                        $this->row($output, [
                            $invoice->invoice_number, $invoice->issuer_name,
                            ...($office ? [$clients->get($invoice->accounting_client_id)] : []),
                            $invoice->invoice_date?->format('d/m/Y'),
                            $invoice->created_at ? date_el($invoice->created_at, true) : null,
                            self::PROCESSING[$status['state']] ?? null,
                            self::ERP[$status['erp'] ?? ''] ?? null, $status['amount'],
                            $status['amountLabel'] ?? ($status['amount'] !== null ? 'Σύνολο' : null),
                        ]);
                    }
                }, 'id');
            } finally {
                fclose($output);
            }
        }, 'invoiceai-parastatika.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param resource $output */
    private function row($output, array $fields): void
    {
        fputcsv($output, array_map($this->safeCell(...), $fields), ';', '"', '', "\r\n");
    }

    private function safeCell(?string $value): string
    {
        $cell = $value ?? '';
        // Quoting a CSV cell does not neutralize formulas. Also handle leading control,
        // whitespace and invisible format characters that spreadsheet importers can trim.
        $suspicious = preg_match('/^(?:[\x00-\x1F\x7F]|[\s\p{Z}\p{C}]*[=+@\-＝＋＠－])/u', $cell);

        return $suspicious === 0 ? $cell : "'".$cell;
    }
}
