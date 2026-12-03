<?php

namespace Tests\Unit;

use App\Services\IssuerRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IssuerRegionTest extends TestCase
{
    #[DataProvider('issuerCases')]
    public function test_it_suggests_only_supported_issuer_geography(?string $vat, ?string $address, bool $mydata, string $kind, ?string $country): void
    {
        $region = IssuerRegion::identify($vat, $address, $mydata);
        $this->assertSame([$kind, $country], [$region['kind'], $region['country']]);
    }

    public static function issuerCases(): array
    {
        return [
            'Greek VAT prefix' => ['EL 123.456.783', null, false, 'domestic', 'GR'],
            'Greek letters' => ['ΕΛ123456783', null, false, 'domestic', 'GR'],
            'Greek address' => [null, 'Αθήνα, Ελλάδα', false, 'domestic', 'GR'],
            'AADE GR issuer' => ['123456783', null, true, 'domestic', 'GR'],
            'German sample' => ['DE123456789', 'Frankfurt, Deutschland', false, 'eu', 'DE'],
            'Cyprus' => ['CY12345678X', null, false, 'eu', 'CY'],
            'Irish address' => [null, 'Dublin, Ireland', false, 'eu', 'IE'],
            'United Kingdom' => ['GB123456789', 'London, United Kingdom', false, 'third_country', 'GB'],
            'Switzerland is not EU' => ['CH123456789', 'Zürich, Schweiz', false, 'third_country', 'CH'],
            'US without EU VAT' => [null, 'New York, USA', false, 'third_country', 'US'],
            'French overseas region is not inferred from currency' => ['GF123456789', null, false, 'third_country', 'GF'],
            'unknown prefix' => ['ZZ123456789', null, false, 'review', null],
            'unknown country' => [null, 'New York', false, 'review', null],
            'bare digits may not be Greek' => ['123456783', null, false, 'review', null],
            'invalid Greek VAT' => ['EL123456789', 'Αθήνα, Ελλάδα', false, 'review', null],
            'conflicting prefix and address' => ['EL123456783', 'Berlin, Germany', false, 'review', null],
            'Northern Ireland VAT context' => ['XI123456789', 'Belfast, Northern Ireland', false, 'review', null],
            'state abbreviation is not a country' => [null, 'Los Angeles, CA', false, 'review', null],
        ];
    }
}
