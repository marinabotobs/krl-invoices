<?php

namespace App\Services;

use App\Models\Invoice;

class SoftoneInvoice
{
    public static function vat(?string $value): string
    {
        return preg_replace('/^(EL|GR)/', '', strtoupper(preg_replace('/\s+/', '', $value ?? '')));
    }

    public static function fingerprint(Invoice $invoice): string
    {
        // Do not store identifiable document numbers or VAT IDs in the transfer audit.
        return hash_hmac('sha256', json_encode([
            self::vat($invoice->issuer_vat),
            mb_strtoupper(preg_replace('/\s+/u', '', trim((string) $invoice->invoice_number))),
            $invoice->invoice_date?->format('Y-m-d'),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function blocker(Invoice $invoice, bool $demo): ?string
    {
        if (trim((string) $invoice->invoice_number) === '' || ! $invoice->invoice_date ||
            (! $demo && ! preg_match('/^\d{9}$/D', self::vat($invoice->issuer_vat)))) {
            return 'Χρειάζονται αριθμός, ημερομηνία και ΑΦΜ εκδότη.';
        }
        if ($invoice->currency !== 'EUR' || $invoice->lineItems->isEmpty() || $invoice->lineItems->count() > 100 ||
            $invoice->discounts->isNotEmpty() || $invoice->otherCharges->isNotEmpty()) {
            return 'Η αποστολή υποστηρίζει απλά τιμολόγια αγορών EUR (1–100 γραμμές), χωρίς εκπτώσεις ή λοιπές χρεώσεις.';
        }
        $net = $tax = 0;
        foreach ($invoice->lineItems as $line) {
            $amount = self::cents($line->line_total);
            if ((float) $line->quantity <= 0 || (float) $line->unit_price < 0 ||
                $amount !== self::cents($line->quantity * $line->unit_price) ||
                $line->vat_rate === null || (float) $line->vat_rate < 0 || (float) $line->vat_rate > 100) {
                return 'Ελέγξτε ποσότητες, τιμές και ΦΠΑ των γραμμών.';
            }
            $net += $amount;
            $tax += (int) round($amount * $line->vat_rate / 100);
        }
        if ($net <= 0 || $net !== self::cents($invoice->subtotal) ||
            $tax !== self::cents($invoice->vat_total) || $net + $tax !== self::cents($invoice->grand_total)) {
            return 'Τα σύνολα του τιμολογίου δεν συμφωνούν. Δεν μπορεί να αποσταλεί.';
        }

        return null;
    }

    public static function quantityField(array $settings): string
    {
        return ($settings['purchase_quantity_field'] ?? null) === 'QTY1' ? 'QTY1' : 'QTY';
    }

    public static function payload(Invoice $invoice, array $settings, array $mapping): array
    {
        $data = ['PURDOC' => [[
            'SERIES' => (int) $settings['series'],
            'SOCURRENCY' => (int) $settings['currency_id'],
            'TRDR' => (int) $mapping['supplier_id'],
            'TRNDATE' => $invoice->invoice_date->format('Y-m-d'),
            'REMARKS' => 'InvoiceAI | '.mb_substr(trim($invoice->invoice_number), 0, 100),
        ]]];
        if (isset($mapping['payment_id'])) {
            $data['PURDOC'][0]['PAYMENT'] = (int) $mapping['payment_id'];
        }
        $quantityField = self::quantityField($settings);
        foreach ($invoice->lineItems as $line) {
            $map = $mapping['lines'][$line->id];
            $row = ['MTRL' => (int) $map['id'], $quantityField => $line->quantity, 'PRICE' => $line->unit_price];
            if (isset($map['vat_id'])) {
                $row['VAT'] = (int) $map['vat_id'];
            }
            if ($map['type'] === 'item') {
                $row['WHOUSE'] = (int) $settings['warehouse'];
            }
            $data[$map['type'] === 'item' ? 'ITELINES' : 'SRVLINES'][] = $row;
        }

        return $data;
    }
}
