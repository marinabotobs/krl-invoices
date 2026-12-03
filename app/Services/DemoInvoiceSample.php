<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class DemoInvoiceSample
{
    private const PATH = 'demo-softone/synthetic-invoice.pdf';

    public static function available(): bool
    {
        return Storage::disk(Invoice::FILE_DISK)->exists(self::PATH);
    }

    public static function file(): UploadedFile
    {
        return new UploadedFile(Storage::disk(Invoice::FILE_DISK)->path(self::PATH), 'invoiceai-sample.pdf', 'application/pdf', null, true);
    }

    public static function matches(UploadedFile $file): bool
    {
        if (! self::available()) {
            return false;
        }
        $expected = hash_file('sha256', self::file()->getPathname());
        $actual = hash_file('sha256', $file->getPathname());

        return is_string($expected) && is_string($actual) && hash_equals($expected, $actual);
    }

    public static function fields(): array
    {
        return [
            'invoice_number' => 'DEMO-1042',
            'invoice_date' => '2026-12-01',
            'issuer' => ['name' => 'Northstar Studio'],
            'customer' => ['name' => 'Atlas Retail'],
            'currency' => 'EUR',
            'totals' => ['subtotal' => 300, 'vat_total' => 72, 'grand_total' => 372],
            'line_items' => [
                ['description' => 'Design services', 'quantity' => 1, 'unit_price' => 240, 'vat_rate' => 24, 'line_total' => 240],
                ['description' => 'Print setup', 'quantity' => 2, 'unit_price' => 30, 'vat_rate' => 24, 'line_total' => 60],
            ],
        ];
    }
}
