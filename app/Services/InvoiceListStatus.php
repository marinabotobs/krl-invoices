<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\SoftoneTransmission;
use Illuminate\Support\Collection;

final class InvoiceListStatus
{
    public static function transfers(iterable $invoices, int $companyId): Collection
    {
        $fingerprints = [];
        foreach ($invoices as $invoice) {
            if ($invoice->accounting_client_id === null && (int) $invoice->company_id === $companyId && $companyId > 0) {
                $fingerprints[$invoice->id] = SoftoneInvoice::fingerprint($invoice);
            }
        }
        if ($fingerprints === []) {
            return collect();
        }
        $records = SoftoneTransmission::query()->where('company_id', $companyId)
            ->where('simulated', SoftoneGateway::demo($companyId))
            ->whereIn('fingerprint', array_unique($fingerprints))->orderBy('id')->get()->keyBy('fingerprint');

        return collect($fingerprints)->map(fn (string $fingerprint) => $records->get($fingerprint));
    }

    /** Comparison only when the firm supplied a Greek VAT ID; nothing is reassigned automatically. */
    public static function recipientCheck(Invoice $invoice): ?string
    {
        $expected = $invoice->accounting_client_id ? $invoice->accountingClient?->vat_number : null;
        if (! $expected || ! preg_match('/^\d{9}$/D', $expected)) {
            return null;
        }
        $observed = strtoupper(preg_replace('/\s+/u', '', trim((string) $invoice->customer_vat)) ?? '');
        if ($observed === '') {
            return 'unknown';
        }
        $vat = preg_replace('/^(EL|GR)/', '', $observed);

        return $vat === $expected ? 'match' : 'mismatch';
    }

    public static function forInvoice(Invoice $invoice, ?SoftoneTransmission $transmission): array
    {
        if ($invoice->mydata_sandbox_cancelled_at) {
            return ['state' => 'cancelled', 'erp' => null, 'amount' => null, 'amountLabel' => null];
        }

        if (in_array($invoice->mydata_sandbox_type, ['5.1', '5.2'], true)) {
            return ['state' => 'credit', 'erp' => null, 'amount' => money_el($invoice->grand_total, $invoice->currency), 'amountLabel' => 'Πιστωτικό'];
        }

        $scan = LocalInvoiceScanner::metadata($invoice->raw_response);
        $order = $scan['order_confirmation'] ?? LocalOrderConfirmation::read($scan['text'] ?? '');
        if ($order !== null) {
            return ['state' => 'order', 'erp' => null, 'amount' => $order['paid'] === null ? null : money_el($order['paid'] / 100), 'amountLabel' => 'Πληρωμή'];
        }

        $state = match (true) {
            in_array(self::recipientCheck($invoice), ['mismatch', 'unknown'], true) => 'review',
            ($scan['complete'] ?? true) === false => 'review',
            $invoice->lineItems->isEmpty() && $scan === null => 'uploaded',
            ! $invoice->totals_match => 'review',
            default => 'analyzed',
        };
        $erp = match ($transmission?->status) {
            'sent' => $transmission->simulated ? 'simulation' : 'sent',
            'sending', 'unknown' => $transmission->simulated ? 'simulation-pending' : 'erp-pending',
            default => null,
        };
        $amount = $state === 'uploaded' || ($scan['observed_totals']['grand_total'] ?? true) === false
            ? null
            : ($invoice->currency ? money_el($invoice->grand_total, $invoice->currency) : number_el($invoice->grand_total, 2));

        return ['state' => $state, 'erp' => $erp, 'amount' => $amount, 'amountLabel' => null];
    }
}
