<?php

namespace App\Services\Aade;

use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;

final class RegistrationLookup
{
    private const URL = 'https://www1.gsis.gr/wsaade/RgWsPublic2/RgWsPublic2';
    public const DEMO_AFM = '000000012';

    public function mode(): ?string
    {
        if (app()->environment('local') && config('aade.registration_demo')) {
            return 'demo';
        }

        // AADE RgWsPublic2 terms §6 require the end user to be identified.
        // Signup visitors are guests; never expose OBS credentials through a guest lookup.
        if (! auth()->check()) {
            return null;
        }

        return config('aade.registration_enabled') && trim((string) config('aade.username')) !== '' &&
            (string) config('aade.password') !== '' ? 'aade' : null;
    }

    public function find(string $afm): array
    {
        $mode = $this->mode();
        if ($mode === 'demo') {
            return $afm === self::DEMO_AFM
                ? ['status' => 'found', 'name' => 'Demo · Αλκυόνη Εμπορική', 'address' => 'Δοκιμαστική οδός 1', 'source' => 'demo', 'activity_code' => '62010000', 'activity' => 'Δοκιμαστική ανάπτυξη λογισμικού']
                : ['status' => 'not_found'];
        }
        if ($mode !== 'aade') {
            return ['status' => 'unavailable'];
        }

        // Credentials never leave the server except in the fixed AADE service request.
        $x = static fn ($value) => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $soap = '<?xml version="1.0"?>'
            .'<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope" xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd" xmlns:typ="http://rgwspublic2/RgWsPublic2" xmlns:svc="http://rgwspublic2/RgWsPublic2Service">'
            .'<env:Header><wsse:Security><wsse:UsernameToken><wsse:Username>'.$x(config('aade.username')).'</wsse:Username><wsse:Password>'.$x(config('aade.password')).'</wsse:Password></wsse:UsernameToken></wsse:Security></env:Header>'
            .'<env:Body><svc:rgWsPublic2AfmMethod><svc:INPUT_REC><typ:afm_called_by/><typ:afm_called_for>'.$x($afm).'</typ:afm_called_for></svc:INPUT_REC></svc:rgWsPublic2AfmMethod></env:Body></env:Envelope>';
        try {
            $response = Http::withHeaders(['Accept' => 'application/xml', 'SOAPAction' => 'POST'])
                ->withOptions(['allow_redirects' => false])->connectTimeout(3)->timeout(9)
                ->withBody($soap, 'application/soap+xml;charset="utf-8"')->post(self::URL);
            $body = $response->body();
            if (! $response->successful() || strlen($body) > 500000 || stripos($body, '<!DOCTYPE') !== false) {
                return ['status' => 'unavailable'];
            }
            $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if (! $xml instanceof SimpleXMLElement || count($xml->xpath('//*[local-name()="Fault"]') ?: []) > 0) {
                return ['status' => 'unavailable'];
            }
            $get = static fn ($node, string $path): string => trim((string) (($node->xpath($path) ?: [])[0] ?? ''));
            $error = $get($xml, '//*[local-name()="error_code"]');
            if ($error !== '') {
                return ['status' => preg_match('/NOT_FOUND|INVALID_AFM/i', $error) ? 'not_found' : 'unavailable'];
            }
            $basic = ($xml->xpath('//*[local-name()="basic_rec"]') ?: [])[0] ?? null;
            if (! $basic instanceof SimpleXMLElement) {
                return ['status' => 'not_found'];
            }
            $field = static fn (string $key): string => $get($basic, './*[local-name()="'.$key.'"]');
            if ($field('afm') !== $afm || $field('onomasia') === '') {
                return ['status' => 'not_found'];
            }

            if ($field('deactivation_flag') === '2') {
                return ['status' => 'inactive'];
            }

            $activity = null;
            foreach ($xml->xpath('//*[local-name()="firm_act_tab"]/*[local-name()="item"]') ?: [] as $item) {
                $read = static fn (string $key): string => $get($item, './*[local-name()="'.$key.'"]');
                if ($read('firm_act_kind') === '1') {
                    $code = $read('firm_act_code');
                    $description = $read('firm_act_descr');
                    if (preg_match('/^[0-9]{2,8}$/D', $code) && $description !== '') {
                        $activity = ['activity_code' => $code, 'activity' => mb_substr($description, 0, 255)];
                        break;
                    }
                }
            }

            return ['status' => 'found', 'name' => mb_substr($field('onomasia'), 0, 255), 'source' => 'aade',
                'address' => mb_substr(implode(', ', array_filter([
                    trim($field('postal_address').' '.$field('postal_address_no')),
                    trim($field('postal_zip_code').' '.$field('postal_area_description')),
                ])), 0, 255)] + ($activity ?? []);
        } catch (Throwable) {
            // Do not log request/response, credentials or AFM.
            return ['status' => 'unavailable'];
        }
    }
}
