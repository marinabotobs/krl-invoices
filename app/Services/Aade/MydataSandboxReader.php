<?php

namespace App\Services\Aade;

use App\Rules\Afm;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;

final class MydataSandboxReader
{
    private const ALLOWED_ENDPOINTS = [
        'sandbox' => 'https://mydataapidev.aade.gr/RequestDocs',
        'production' => 'https://mydatapi.aade.gr/myDATA/RequestDocs',
    ];

    public static function configured(): bool
    {
        return app()->environment(['local', 'testing']) && self::endpoint('sandbox') !== null
            && config('mydata.sandbox.enabled')
            && self::validCredentials(config('mydata.sandbox.user'), config('mydata.sandbox.key'), config('mydata.sandbox.recipient'));
    }

    public static function clientAvailable(string $environment = 'sandbox'): bool
    {
        if (self::endpoint($environment) === null) {
            return false;
        }

        return match ($environment) {
            'sandbox' => app()->environment('testing') || (app()->environment('local') && ! config('app.debug')),
            'production' => app()->environment('production') && ! config('app.debug')
                && config('mydata.client_environments.production.enabled') === true,
            default => false,
        };
    }

    private static function endpoint(string $environment): ?string
    {
        if (! isset(self::ALLOWED_ENDPOINTS[$environment])) {
            return null;
        }
        $endpoint = config("mydata.client_environments.{$environment}.endpoint");

        return $endpoint === self::ALLOWED_ENDPOINTS[$environment] ? $endpoint : null;
    }

    public static function validCredentials(mixed $user, mixed $key, mixed $recipient): bool
    {
        foreach ([$user, $key] as $value) {
            if (! is_string($value) || ! preg_match('/\A[\x21-\x7e]{1,250}\z/D', $value)) {
                return false;
            }
        }

        return is_string($recipient) && Afm::isValid($recipient);
    }

    /** @return ?array{documents:array, cancelledMarks:array, partial:bool} */
    public function fetch(): ?array
    {
        return self::configured()
            ? $this->request(self::endpoint('sandbox'), config('mydata.sandbox.user'), config('mydata.sandbox.key'), config('mydata.sandbox.recipient'))
            : null;
    }

    /** @return ?array{documents:array, cancelledMarks:array, partial:bool} */
    public function fetchForClient(string $user, string $key, string $recipient, string $environment = 'sandbox'): ?array
    {
        return self::clientAvailable($environment) && self::validCredentials($user, $key, $recipient)
            ? $this->request(self::endpoint($environment), $user, $key, $recipient)
            : null;
    }

    private function request(string $endpoint, string $user, string $key, string $recipient): ?array
    {
        try {
            // Exact allowlisted host and read-only method. No taxpayer or dates from the browser.
            $response = Http::withHeaders([
                'aade-user-id' => $user,
                'ocp-apim-subscription-key' => $key,
                'Accept' => 'application/xml',
            ])->withoutRedirecting()->connectTimeout(3)->timeout(12)->get($endpoint, [
                'mark' => '0',
                'entityVatNumber' => $recipient,
                'dateFrom' => now('Europe/Athens')->subDays(30)->format('d/m/Y'),
                'dateTo' => now('Europe/Athens')->format('d/m/Y'),
            ]);
            $body = $response->body();
            if (! $response->successful() || strlen($body) > 2_000_000 || stripos($body, '<!DOCTYPE') !== false) {
                return null;
            }
            $flags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
            $xml = @simplexml_load_string($body, SimpleXMLElement::class, $flags);
            // The AADE sandbox may serialize RequestedDoc as escaped XML in a WCF string.
            if ($xml instanceof SimpleXMLElement && $xml->getName() === 'string'
                && ($xml->xpath('self::*[namespace-uri()="http://schemas.microsoft.com/2003/10/Serialization/"]') ?: []) !== []) {
                $inner = trim((string) $xml);
                if (($xml->xpath('./*') ?: []) !== [] || $inner === '' || stripos($inner, '<!DOCTYPE') !== false) {
                    return null;
                }
                $xml = @simplexml_load_string($inner, SimpleXMLElement::class, $flags);
            }
            if (! $xml instanceof SimpleXMLElement || $xml->getName() !== 'RequestedDoc'
                || ($xml->xpath('self::*[namespace-uri()="http://www.aade.gr/myDATA/invoice/v1.0"]') ?: []) === []
                || ($xml->xpath('//*[local-name()="Fault" or local-name()="errors"]') ?: []) !== []) {
                return null;
            }

            return self::documents($xml, $recipient);
        } catch (Throwable) {
            // Do not log request headers, response body, taxpayer, or amounts.
            return null;
        }
    }

    private static function documents(SimpleXMLElement $xml, string $recipient): array
    {
        $read = static function (SimpleXMLElement $node, string ...$path): string {
            $xpath = './'.implode('/', array_map(fn ($tag) => '*[local-name()="'.$tag.'"]', $path));

            return trim((string) (($node->xpath($xpath) ?: [])[0] ?? ''));
        };
        $documentNodes = $xml->xpath('./*[local-name()="invoicesDoc"]/*[local-name()="invoice"]') ?: [];
        $cancelled = [];
        foreach ($xml->xpath('./*[local-name()="cancelledInvoicesDoc"]//*[local-name()="invoiceMark"]') ?: [] as $mark) {
            $value = trim((string) $mark);
            if (preg_match('/\A[1-9][0-9]{0,18}\z/D', $value)) {
                $cancelled[$value] = $value;
            }
        }
        $out = [];
        foreach ($documentNodes as $node) {
            $mark = $read($node, 'mark');
            $type = $read($node, 'invoiceHeader', 'invoiceType');
            if (! preg_match('/\A[1-9][0-9]{0,18}\z/D', $mark)
                || isset($cancelled[$mark])
                || ! in_array($type, ['1.1', '2.1', '5.1', '5.2'], true)
                || $read($node, 'issuer', 'country') !== 'GR'
                || $read($node, 'counterpart', 'country') !== 'GR'
                || $read($node, 'counterpart', 'vatNumber') !== $recipient) {
                continue;
            }

            $correlated = array_values(array_unique(array_filter(array_map(
                fn ($ref) => trim((string) $ref),
                $node->xpath('./*[local-name()="invoiceHeader"]/*[local-name()="correlatedInvoices"]') ?: []
            ), fn ($mark) => preg_match('/\A[1-9][0-9]{0,18}\z/D', $mark))));
            if ($type === '5.1' && $correlated === []) {
                continue;
            }

            $currency = $read($node, 'invoiceHeader', 'currency');
            if ($currency !== '' && $currency !== 'EUR') {
                continue;
            }
            $net = self::amount($read($node, 'invoiceSummary', 'totalNetValue'));
            $vat = self::amount($read($node, 'invoiceSummary', 'totalVatAmount'));
            $gross = self::amount($read($node, 'invoiceSummary', 'totalGrossValue'));
            if ($net === null || $vat === null || $gross === null) {
                continue;
            }

            $lineNodes = $node->xpath('./*[local-name()="invoiceDetails"]') ?: [];
            $lines = [];
            foreach (array_slice($lineNodes, 0, 40) as $line) {
                $position = $read($line, 'lineNumber');
                $lineNet = self::amount($read($line, 'netValue'));
                $lineVat = self::amount($read($line, 'vatAmount'));
                if (preg_match('/\A[1-9][0-9]{0,8}\z/D', $position) && $lineNet !== null && $lineVat !== null) {
                    $lines[] = [$position, $lineNet, $lineVat];
                }
            }

            $out[$mark] = [
                'number' => mb_substr(trim($read($node, 'invoiceHeader', 'series').' '.$read($node, 'invoiceHeader', 'aa')), 0, 45),
                'mark' => $mark,
                'type' => $type, 'correlated' => $correlated,
                'uid' => preg_match('/\A[0-9a-fA-F]{40}\z/D', $read($node, 'uid')) ? $read($node, 'uid') : null,
                'issuerVat' => preg_match('/\A[0-9]{9}\z/D', $read($node, 'issuer', 'vatNumber')) ? $read($node, 'issuer', 'vatNumber') : null,
                'supplier' => mb_substr($read($node, 'issuer', 'name') ?: 'ΑΦΜ εκδότη '.$read($node, 'issuer', 'vatNumber'), 0, 160),
                'date' => mb_substr($read($node, 'invoiceHeader', 'issueDate'), 0, 30),
                'net' => $net, 'vat' => $vat, 'gross' => $gross, 'lines' => $lines, 'partialLines' => count($lineNodes) > count($lines),
            ];
        }

        return [
            'documents' => array_values(array_slice($out, 0, 25)),
            'cancelledMarks' => array_values($cancelled),
            'partial' => count($out) > 25
                || $read($xml, 'continuationToken', 'nextPartitionKey') !== ''
                || $read($xml, 'continuationToken', 'nextRowKey') !== '',
        ];
    }

    private static function amount(string $input): ?string
    {
        return preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/D', $input) ? $input : null;
    }
}
