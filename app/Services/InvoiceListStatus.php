<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\SoftoneTransmission;

final class InvoiceListStatus
{
    public static function forInvoice(Invoice $invoice, ?SoftoneTransmission $transmission): array
    {
        $scan = LocalInvoiceScanner::metadata($invoice->raw_response);
        $order = $scan['order_confirmation'] ?? LocalOrderConfirmation::read($scan['text'] ?? '');
        if ($order !== null) {
            return ['state' => 'order', 'erp' => null, 'amount' => $order['paid'] === null ? null : money_el($order['paid'] / 100), 'amountLabel' => 'Πληρωμή'];
        }

        $state = match (true) {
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
