<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;

final class PdfInvoiceBatchClaude
{
    public const HAIKU = 'claude-haiku-5-5';

    public function extract(string $path): array
    {
        $extractor = app(ClaudeInvoiceExtractor::class);
        if (!config('invoice-pdf-batches.haiku_enabled')) {
            return $extractor->extractBatchInvoice($path,Invoice::FILE_DISK);
        }

        // Do not fail over on an API refusal or an ambiguous document classification.
        // Fall back only if a successful extraction fails deterministic content checks.
        $data = $extractor->extractBatchInvoice($path,Invoice::FILE_DISK,self::HAIKU);
        $printed = app(PdfInvoiceBatchProcessor::class)->printedInvoiceNumber(Storage::disk(Invoice::FILE_DISK)->path($path));

        if (!self::verified($data,$printed)) {
            $data = $extractor->extractBatchInvoice($path,Invoice::FILE_DISK);
        }

        return $data;
    }

    public static function verified(array $data, ?string $printed): bool
    {
        $normal = static fn (string $number): string => preg_replace('/[^\pL\pN]/u','',strtr(mb_strtoupper($number),
            ['Τ'=>'T','Π'=>'P','Υ'=>'Y','Ε'=>'E','Σ'=>'S'])) ?? '';
        if ($printed === null || !is_string($data['invoice_number'] ?? null)
            || $normal($printed) === '' || $normal($printed) !== $normal($data['invoice_number'])) return false;

        $t = $data['totals'] ?? [];
        foreach (['subtotal','vat_total','grand_total'] as $name) {
            if (!is_numeric($t[$name] ?? null)) return false;
        }
        $charges = array_sum(array_map(fn ($item) => (float)($item['amount'] ?? 0),$data['other_charges'] ?? []));
        $discounts = array_sum(array_map(fn ($item) => (float)($item['amount'] ?? 0),$data['discounts'] ?? []));

        return abs((float)$t['subtotal']+(float)$t['vat_total']+$charges-$discounts-(float)$t['grand_total']) < .021;
    }
}
