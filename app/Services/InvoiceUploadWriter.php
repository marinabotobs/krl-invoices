<?php

namespace App\Services;

use App\Models\{Invoice,InvoiceLineItem,InvoiceDiscount,InvoiceOtherCharge};

final class InvoiceUploadWriter
{
    public static function persist(array $extractedData, string $path, string $originalFilename, int $userId, ?int $companyId, ?int $clientId): Invoice
    {
        $invoice = Invoice::create([
            'user_id' => $userId,
            'company_id' => $companyId,
            'accounting_client_id' => $clientId,
            'invoice_number' => $extractedData['invoice_number'] ?? null,
            'invoice_date' => $extractedData['invoice_date'] ?? null,
            'issuer_name' => $extractedData['issuer']['name'],
            'issuer_vat' => $extractedData['issuer']['vat_number'] ?? null,
            'issuer_address' => $extractedData['issuer']['address'] ?? null,
            'customer_name' => $extractedData['customer']['name'] ?? null,
            'customer_vat' => $extractedData['customer']['vat_number'] ?? null,
            'customer_address' => $extractedData['customer']['address'] ?? null,
            'currency' => $extractedData['currency'] ?? null,
            'subtotal' => $extractedData['totals']['subtotal'] ?? 0,
            'vat_total' => $extractedData['totals']['vat_total'] ?? 0,
            'grand_total' => $extractedData['totals']['grand_total'] ?? 0,
            'file_path' => $path,
            'original_filename' => $originalFilename,
            'raw_response' => $extractedData['raw_response'] ?? null,
        ]);

        if (! empty($extractedData['line_items'])) {
            foreach ($extractedData['line_items'] as $item) {
                InvoiceLineItem::create([
                    'invoice_id' => $invoice->id,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'] ?? 1,
                    'unit_price' => $item['unit_price'] ?? 0,
                    'vat_rate' => $item['vat_rate'] ?? null,
                    'line_total' => $item['line_total'] ?? 0,
                ]);
            }
        }

        if (! empty($extractedData['discounts'])) {
            foreach ($extractedData['discounts'] as $discount) {
                InvoiceDiscount::create([
                    'invoice_id' => $invoice->id,
                    'description' => $discount['description'],
                    'amount' => $discount['amount'] ?? 0,
                ]);
            }
        }

        if (! empty($extractedData['other_charges'])) {
            foreach ($extractedData['other_charges'] as $charge) {
                InvoiceOtherCharge::create([
                    'invoice_id' => $invoice->id,
                    'description' => $charge['description'],
                    'amount' => $charge['amount'] ?? 0,
                ]);
            }
        }

        return $invoice;
    }
}
