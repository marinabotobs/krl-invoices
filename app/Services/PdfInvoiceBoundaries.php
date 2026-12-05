<?php

namespace App\Services;

final class PdfInvoiceBoundaries
{
    public static function markers(string $text): array
    {
        $upper = strtr(mb_strtoupper(mb_substr($text, 0, 10000)), [
            'Ά'=>'Α','Έ'=>'Ε','Ή'=>'Η','Ί'=>'Ι','Ό'=>'Ο','Ύ'=>'Υ','Ώ'=>'Ω','Ϊ'=>'Ι','Ϋ'=>'Υ',
        ]);
        $head = implode("\n", array_slice(preg_split('/\R/u', ltrim($upper)) ?: [], 0, 30));
        $number = null;
        if (preg_match('/(?:INVOICE\h*(?:NUMBER|NO\.?|#)|ΑΡΙΘΜΟΣ\h+(?:ΠΑΡΑΣΤΑΤΙΚΟΥ|ΤΙΜΟΛΟΓΙΟΥ)|(?:ΤΙΜΟΛΟΓΙΟ|INVOICE)\h*[#:])\h*[:#-]?\h*([A-ZΑ-Ω0-9][A-ZΑ-Ω0-9\/.-]{0,30})/u', $head, $m)
            && preg_match('/[0-9]/', $m[1])) {
            $number = $m[1];
        }
        $invoiceHeader = preg_match('/\bΤΙΜΟΛΟΓΙΟ\h+ΠΑΡΟΧΗΣ\h+ΥΠΗΡΕΣΙΩΝ\b/u', $head) === 1;
        $agreement = preg_match('/^\h*(?:ΙΔΙΩΤΙΚΟ\h+ΣΥΜΦΩΝΗΤΙΚΟ|ΠΡΟΣΥΜΦΩΝΟ|PRIVATE\h+AGREEMENT)\b/mu', $head) === 1;
        if ($number === null && $invoiceHeader
            && preg_match('/(?:ΤΙΜΟΛΟΓΙΟ\h+ΠΑΡΟΧΗΣ\h+ΥΠΗΡΕΣΙΩΝ|ΑΡΙΘΜΟΣ)\h+(ΤΠΥ[A-ZΑ-Ω0-9.-]*\h*\d+[A-ZΑ-Ω0-9.-]*)\b/u', $head, $m)) {
            $number = preg_replace('/\h+/u', '', $m[1]);
        }
        $issuer = preg_match('/(?:ΑΦΜ\h+ΕΚΔΟΤΗ|ISSUER\h+(?:VAT|TAX)\h*(?:ID)?|SUPPLIER\h+VAT)\h*[:.-]?\h*(?:EL|GR)?\h*([0-9]{9})\b/u', $head, $m)
            ? $m[1] : null;
        if ($issuer === null && $invoiceHeader
            && preg_match('/Α\.?Φ\.?Μ\.?\s*[:.]?\s*(?:EL|GR)?\s*([0-9]{9})\b/u', $head, $m)) {
            $issuer = $m[1];
        }
        $page = $total = null;
        if (preg_match('/(?:ΣΕΛΙΔΑ|ΣΕΛ\.|PAGE)\h*:?\h*([1-9][0-9]{0,2})\h*(?:\/|ΑΠΟ|OF)\h*([1-9][0-9]{0,2})\b/u', $upper, $m)
            && (int) $m[1] <= (int) $m[2]) {
            $page = (int) $m[1];
            $total = (int) $m[2];
        }

        $firstPage = $invoiceHeader && $issuer !== null && $page === null
            && preg_match('/\bΣΕΛΙΔΑ\h*:?\h*1\h*$/mu', $upper) === 1;
        $strongStart = $agreement || $firstPage || ($invoiceHeader && $number !== null);

        $kind = $agreement ? 'agreement' : (($invoiceHeader || $number !== null
            || preg_match('/^\h*(?:ΠΙΣΤΩΤΙΚΟ\h+ΤΙΜΟΛΟΓΙΟ|COMMERCIAL\h+INVOICE|TAX\h+INVOICE)\b/mu',$head)) ? 'invoice' : 'unknown');

        return compact('number', 'issuer', 'page', 'total', 'strongStart', 'kind');
    }

    /** @param list<array> $pages */
    public static function propose(array $pages): array
    {
        if ($pages === []) {
            return ['ranges' => [], 'review' => []];
        }

        $ranges = $review = [];
        $start = 1;
        $identity = $pages[0];
        $previous = $identity;
        foreach (array_slice($pages, 1, null, true) as $i => $current) {
            $position = $i + 1;
            $changed = $current['number'] !== null && $identity['number'] !== null && $current['number'] !== $identity['number'];
            $differentIssuer = $current['issuer'] !== null && $identity['issuer'] !== null && $current['issuer'] !== $identity['issuer'];
            $continued = ($current['page'] ?? 0) > 1;
            $sequence = $continued && $previous['page'] !== null && $current['page'] === $previous['page'] + 1
                && $previous['total'] === $current['total'];
            $conflict = $continued && ($changed || $differentIssuer);
            $freshHeader = !$continued && ($current['strongStart'] ?? false)
                && ($current['number'] === null || $identity['number'] !== $current['number'] || $differentIssuer);
            if ($current['page'] === 1 || $freshHeader || (!$continued && ($changed || ($differentIssuer && $current['number'] !== null)))) {
                $ranges[] = [$start, $position - 1];
                $start = $position;
                $identity = $current;
                if ($previous['page'] !== null && $previous['page'] < $previous['total']) {
                    $review[] = $position;
                }
            } elseif ($conflict || (!$sequence && ($continued || $current['number'] === null || $identity['number'] === null
                || $current['issuer'] === null || $identity['issuer'] === null))) {
                // Stay grouped when uncertain, but flag that boundary for review.
                $review[] = $position;
            }
            $previous = $current;
        }
        $ranges[] = [$start, count($pages)];

        return ['ranges' => $ranges, 'review' => $review];
    }

    public static function parseRanges(string $text, int $pages): ?array
    {
        $expected = 1;
        $out = [];
        foreach (explode(',', str_replace(['–', '—'], '-', $text)) as $part) {
            if (! preg_match('/\A\s*([1-9][0-9]{0,2})(?:\s*-\s*([1-9][0-9]{0,2}))?\s*\z/D', $part, $m)) {
                return null;
            }
            $first = (int) $m[1];
            $last = isset($m[2]) ? (int) $m[2] : $first;
            if ($first !== $expected || $last < $first || $last > $pages) {
                return null;
            }
            $out[] = [$first, $last];
            $expected = $last + 1;
        }

        return $expected === $pages + 1 ? $out : null;
    }
}
