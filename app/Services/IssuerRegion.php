<?php

namespace App\Services;

use App\Models\Invoice;
use App\Rules\Afm;

/**
 * An indication of the issuer's geography, not a VAT validation or tax decision.
 * Bare identifiers and currency alone are not evidence of issuer country.
 */
final class IssuerRegion
{
    private const EU = 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE';

    private const ISO = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';

    private const ADDRESS_COUNTRIES = [
        'GR' => ['greece', 'hellas', 'ελλάδα', 'ελλαδα', 'ελλάς'],
        'DE' => ['germany', 'deutschland', 'γερμανία', 'γερμανια'],
        'FR' => ['france', 'γαλλία'], 'IT' => ['italy', 'italia', 'ιταλία'],
        'ES' => ['spain', 'españa', 'ισπανία'], 'PT' => ['portugal', 'πορτογαλία'],
        'CY' => ['cyprus', 'κύπρος', 'κυπρος'], 'AT' => ['austria', 'österreich', 'αυστρία'],
        'BE' => ['belgium', 'belgië', 'belgique', 'βέλγιο'], 'NL' => ['netherlands', 'nederland', 'ολλανδία'],
        'IE' => ['ireland', 'ιρλανδία'], 'LU' => ['luxembourg'], 'MT' => ['malta', 'μάλτα'],
        'BG' => ['bulgaria', 'βουλγαρία'], 'RO' => ['romania', 'românia', 'ρουμανία'],
        'PL' => ['poland', 'polska', 'πολωνία'], 'CZ' => ['czechia', 'czech republic'],
        'SK' => ['slovakia'], 'SI' => ['slovenia'], 'HR' => ['croatia'], 'HU' => ['hungary'],
        'DK' => ['denmark', 'danmark'], 'SE' => ['sweden', 'sverige'], 'FI' => ['finland', 'suomi'],
        'EE' => ['estonia'], 'LV' => ['latvia'], 'LT' => ['lithuania'],
        'GB' => ['united kingdom', 'great britain', 'england', 'scotland', 'wales', 'ηνωμένο βασίλειο'],
        'US' => ['united states of america', 'united states', 'u.s.a', 'usa', 'ηπα', 'η.π.α'],
        'CA' => ['canada', 'καναδάς'], 'CH' => ['switzerland', 'schweiz', 'suisse', 'ελβετία'],
        'NO' => ['norway', 'norge', 'νορβηγία'], 'IS' => ['iceland', 'ισλανδία'],
        'CN' => ['china', 'κίνα'], 'JP' => ['japan', 'ιαπωνία'], 'TR' => ['turkey', 'türkiye', 'τουρκία'],
        'AU' => ['australia', 'αυστραλία'], 'AE' => ['united arab emirates', 'uae'],
        'MC' => ['monaco', 'μονακό'],
    ];

    public static function forInvoice(Invoice $invoice): array
    {
        // The current myDATA importer accepts only XML records with explicit issuer country GR.
        return self::identify($invoice->issuer_vat, $invoice->issuer_address, $invoice->mydata_sandbox_mark !== null);
    }

    /** @return array{kind:string,country:?string,label:string} */
    public static function identify(?string $vat, ?string $address, bool $verifiedDomesticSource = false): array
    {
        $rawVat = mb_strtoupper(trim((string) $vat));
        $rawVat = preg_replace('/[\s.\-\x{00a0}]+/u', '', $rawVat) ?? '';
        if (str_starts_with($rawVat, 'ΕΛ')) {
            $rawVat = 'EL'.mb_substr($rawVat, 2);
        }

        $prefixCountry = null;
        if (preg_match('/\A([A-Z]{2})([A-Z0-9]{5,16})\z/', $rawVat, $m) && preg_match('/[0-9]/', $m[2])) {
            $prefixCountry = $m[1] === 'EL' ? 'GR' : $m[1];
            if (! in_array($prefixCountry, explode(' ', self::ISO), true)
                || ($prefixCountry === 'GR' && ! Afm::isValid($m[2]))) {
                return self::review();
            }
        }

        if ($prefixCountry === null && preg_match('/\A[A-Z]{2}(?=[A-Z0-9]*[0-9])/', $rawVat)) {
            return self::review();
        }

        $addressCountry = self::fromAddress($address);
        if ($addressCountry === 'XI'
            || ($prefixCountry && $addressCountry && $prefixCountry !== $addressCountry)
            || ($verifiedDomesticSource && (($prefixCountry && $prefixCountry !== 'GR') || ($addressCountry && $addressCountry !== 'GR')))) {
            return self::review();
        }

        $country = $verifiedDomesticSource ? 'GR' : ($prefixCountry ?? $addressCountry);
        if (! $country) {
            return self::review();
        }

        return match (true) {
            $country === 'GR' => ['kind' => 'domestic', 'country' => $country, 'label' => 'Ελλάδα'],
            in_array($country, explode(' ', self::EU), true) => ['kind' => 'eu', 'country' => $country, 'label' => 'Ευρωπαϊκή Ένωση'],
            default => ['kind' => 'third_country', 'country' => $country, 'label' => 'Τρίτη χώρα'],
        };
    }

    private static function fromAddress(?string $address): ?string
    {
        $address = mb_strtolower(trim((string) $address));
        $address = rtrim($address, " \n\r\t.,;");
        if (preg_match('/(?:^|[\s,;])(?:northern ireland|βόρεια ιρλανδία)(?:\s*[,;]\s*(?:united kingdom|uk))?$/uD', $address)) {
            return 'XI';
        }
        foreach (self::ADDRESS_COUNTRIES as $code => $names) {
            // Use whole country names at the end of the issuer block, never from a city,
            // the recipient's data, or a two-letter state/region abbreviation.
            foreach ($names as $name) {
                if (preg_match('/(?:^|[\s,;])'.preg_quote($name, '/').'$/uD', $address)) {
                    return $code;
                }
            }
        }

        return null;
    }

    private static function review(): array
    {
        return ['kind' => 'review', 'country' => null, 'label' => 'Χώρα εκδότη προς έλεγχο'];
    }
}
