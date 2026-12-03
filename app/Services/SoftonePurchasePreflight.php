<?php

namespace App\Services;

use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class SoftonePurchasePreflight
{
    private const TABLES = ['ITELINES', 'SRVLINES'];

    public static function locateInfo(array $settings): string
    {
        $quantityField = SoftoneInvoice::quantityField($settings);

        return "PURDOC:NETAMNT,VATAMNT,SUMAMNT;ITELINES:MTRL,$quantityField,PRICE,VAT,LINEVAL,VATAMNT,WHOUSE"
            .";SRVLINES:MTRL,$quantityField,PRICE,VAT,LINEVAL,VATAMNT;VATANAL:VAT,VAT_VAT_PERCNT";
    }

    public static function headerMatches(array $calculated, Invoice $invoice): bool
    {
        $headers = $calculated['data']['PURDOC'] ?? null;
        if (($calculated['success'] ?? false) !== true || ! is_array($headers)
            || ! array_is_list($headers) || count($headers) !== 1 || ! is_array($headers[0])) {
            return false;
        }
        foreach (['NETAMNT' => $invoice->subtotal, 'VATAMNT' => $invoice->vat_total, 'SUMAMNT' => $invoice->grand_total] as $field => $expected) {
            if (! self::equalDecimal($headers[0][$field] ?? null, $expected)) {
                return false;
            }
        }

        return true;
    }

    public static function linesMatch(array $calculated, Invoice $invoice, array $settings, array $mapping): bool
    {
        $data = $calculated['data'] ?? null;
        if (! is_array($data)) {
            return false;
        }
        $rates = self::vatRates($data['VATANAL'] ?? null);
        if ($rates === null) {
            return false;
        }

        $expected = ['ITELINES' => [], 'SRVLINES' => []];
        foreach ($invoice->lineItems as $line) {
            $map = $mapping['lines'][$line->id];
            $expected[$map['type'] === 'item' ? 'ITELINES' : 'SRVLINES'][] = [$line, $map];
        }

        $quantityField = SoftoneInvoice::quantityField($settings);
        $usedRates = [];
        foreach (self::TABLES as $table) {
            // Omission of an unused table is fine; null, invalid rows, or a wrong count are not.
            $rows = array_key_exists($table, $data) ? $data[$table] : [];
            if (! is_array($rows) || ! array_is_list($rows) || count($rows) !== count($expected[$table])) {
                return false;
            }
            foreach ($expected[$table] as $i => [$line, $map]) {
                // Both tables must echo the rows in request order. No speculative line-number matching.
                $row = $rows[$i];
                if (! is_array($row) || self::id($row['MTRL'] ?? null) !== (int) $map['id']
                    || ($table === 'ITELINES' && self::id($row['WHOUSE'] ?? null) !== (int) $settings['warehouse'])
                    || ! self::equalDecimal($row[$quantityField] ?? null, $line->quantity)
                    || ! self::equalDecimal($row['PRICE'] ?? null, $line->unit_price)
                    || ! self::equalDecimal($row['LINEVAL'] ?? null, $line->line_total)) {
                    return false;
                }

                // VAT is an ERP category ID, never a rate. Resolve it only through the explicit VATANAL percentage.
                $vatId = self::id($row['VAT'] ?? null);
                if ($vatId === null || ! isset($rates[$vatId])
                    || (isset($map['vat_id']) && $vatId !== (int) $map['vat_id'])
                    || ! self::equalDecimal($rates[$vatId], $line->vat_rate)) {
                    return false;
                }
                $expectedVat = BigDecimal::of($line->line_total)->multipliedBy($line->vat_rate)
                    ->dividedBy(100, 2, RoundingMode::HALF_UP);
                if (! self::equalDecimal($row['VATAMNT'] ?? null, $expectedVat)) {
                    return false;
                }
                $usedRates[$vatId] = true;
            }
        }

        return count($usedRates) === count($rates);
    }

    private static function vatRates(mixed $rows): ?array
    {
        if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
            return null;
        }
        $rates = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                return null;
            }
            $id = self::id($row['VAT'] ?? null);
            $rate = self::decimal($row['VAT_VAT_PERCNT'] ?? null);
            if ($id === null || isset($rates[$id]) || $rate === null || $rate->isNegative() || $rate->isGreaterThan(100)) {
                return null;
            }
            $rates[$id] = $rate;
        }

        return $rates;
    }

    private static function id(mixed $value): ?int
    {
        if (! is_int($value) && (! is_string($value) || ! preg_match('/\A[0-9]{1,10}\z/', $value))) {
            return null;
        }
        $id = (int) $value;

        return $id > 0 && $id <= 2147483647 ? $id : null;
    }

    private static function equalDecimal(mixed $value, mixed $expected): bool
    {
        $left = self::decimal($value);
        $right = self::decimal($expected);

        return $left !== null && $right !== null && $left->isEqualTo($right);
    }

    private static function decimal(mixed $value): ?BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }
        if (is_float($value) && is_finite($value)) {
            $value = json_encode($value);
        } elseif (is_int($value)) {
            $value = (string) $value;
        }
        if (! is_string($value) || ! preg_match('/\A-?[0-9]{1,18}(?:\.[0-9]{1,16})?\z/', $value)) {
            return null;
        }

        return BigDecimal::of($value);
    }
}
