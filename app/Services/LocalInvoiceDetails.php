<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class LocalInvoiceDetails
{
    public function forInvoice(Invoice $invoice, ?array $metadata): array
    {
        $binary = config('softone.local_pdftotext');
        if (! LocalInvoiceScanner::available() || ($metadata['source'] ?? null) !== 'pdf_text'
            || $invoice->currency !== 'EUR' || ($metadata['observed_totals']['grand_total'] ?? false) !== true
            || ! is_string($binary) || ! is_executable($binary) || $invoice->fileDisk() !== Invoice::FILE_DISK
            || ! str_ends_with(strtolower($invoice->file_path), '.pdf')) {
            return [];
        }

        try {
            $file = Storage::disk(Invoice::FILE_DISK)->path($invoice->file_path);
            $process = new Process([$binary, '-enc', 'UTF-8', '-layout', '-f', '1', '-l', '8', $file, '-'], timeout: 5);
            $process->run();

            return $process->isSuccessful() ? self::parse($process->getOutput(), (float) $invoice->grand_total) : [];
        } catch (Throwable) {
            return [];
        }
    }

    public static function parse(string $text, float $grandTotal): array
    {
        $rows = [];
        $sum = 0;
        $unitAmount = '€\h*(-?(?:\d{1,3}(?:,\d{3})+|\d+)\.\d{2,6})';
        $money = '€\h*(-?(?:\d{1,3}(?:,\d{3})+|\d+)\.\d{2})';
        $number = static fn ($value) => (float) str_replace(',', '', $value);

        foreach (explode("\f", $text) as $pageIndex => $page) {
            if (! preg_match('/^\h*Pos\h+Product\h+Unit\h+Quantity\h+Unit Price\h+Total\h*\(excl\.\h*VAT\)\h+Tax\h+Total\h*$/mi', $page, $header, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach (explode("\n", substr($page, $header[0][1] + strlen($header[0][0]))) as $line) {
                if (! preg_match('/^\h*\d+\h+\S/u', $line) || ! str_contains($line, '€')) {
                    continue;
                }
                $pattern = '/^\h*(\d+)\h+(\S.*?)\h{2,}([\p{L}%][\p{L}%\p{N}-]*)\h{2,}((?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d{1,4})?)\h{2,}'
                    .$unitAmount.'\h{2,}'.$money.'\h{2,}'.$money.'(?:[A-Z]\d{1,3})?\h{2,}'.$money.'\h*$/uD';
                if (! preg_match($pattern, $line, $m) || (int) $m[1] !== count($rows) + 1
                    || count($rows) >= 150 || mb_strlen($m[2]) > 250) {
                    return [];
                }
                $net = SoftoneInvoice::cents($number($m[6]));
                $tax = SoftoneInvoice::cents($number($m[7]));
                $gross = SoftoneInvoice::cents($number($m[8]));
                if ($net + $tax !== $gross) {
                    return [];
                }
                $rows[] = ['page' => $pageIndex + 1, 'position' => (int) $m[1], 'description' => $m[2], 'unit' => $m[3],
                    'quantity' => $number($m[4]), 'price' => $number($m[5]), 'tax' => $tax / 100, 'total' => $gross / 100];
                $sum += $gross;
            }
        }

        return $sum === SoftoneInvoice::cents($grandTotal) ? $rows : [];
    }
}
