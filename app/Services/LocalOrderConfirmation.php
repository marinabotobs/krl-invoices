<?php

namespace App\Services;

final class LocalOrderConfirmation
{
    /** Read printed totals for order confirmations without treating the payment as a VAT amount. */
    public static function read(string $text): ?array
    {
        if (! preg_match('/this\s+order\s+confirmation\s+is\s+not\s+a\s+tax\s+invoice/iu', $text)) {
            return null;
        }
        // Some PDF generators place bidi directional marks in front of each price.
        $text = preg_replace('/\p{Cf}/u', '', $text) ?? '';
        $amount = '(\d{1,3}(?:,\d{3})+\.\d{2}|\d+\.\d{2}|\d+,\d{2})';
        $field = static function (string $regex) use ($text): ?int {
            if (preg_match_all($regex, $text, $matches) !== 1) {
                return null;
            }
            $digits = preg_replace('/\D/', '', $matches[1][0]);

            return strlen($digits) < 11 ? (int) $digits : null;
        };
        $gross = $field('/^\h*Total\h+in\h+EUR\h*\(incl\.\h*VAT\)\h+'.$amount.'\h*$/miu');
        $discount = $field('/^\h*Discount\h+'.$amount.'\h*$/miu');
        $paid = $field('/^\h*(?:Visa|Mastercard|Credit\h+card|Debit\h+card)(?:\h*:\h*[^\r\n]*?)?\h{2,}'.$amount.'\h*$/miu');
        if ($gross === null) {
            // A card line has no explicit currency by itself. Do not label it EUR.
            $paid = $discount = null;
        }
        $reconciled = $gross !== null && $discount !== null && $paid !== null && $gross - $discount === $paid;

        return ['gross' => $gross, 'discount' => $discount, 'paid' => $paid, 'reconciled' => $reconciled];
    }
}
