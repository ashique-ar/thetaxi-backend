<?php

use App\Support\BusinessPostalAddress;

it('builds visible postal address lines and schema from complete configured facts', function () {
    $settings = [
        'business_address_street' => '42 Example Road',
        'business_address_locality' => 'Example City',
        'business_address_region' => 'Example Region',
        'business_address_postal_code' => '12345',
        'business_address_country' => 'Example Country',
    ];

    expect(BusinessPostalAddress::schemaValue($settings))->toBe([
        '@type' => 'PostalAddress',
        'streetAddress' => '42 Example Road',
        'addressLocality' => 'Example City',
        'addressCountry' => 'Example Country',
        'addressRegion' => 'Example Region',
        'postalCode' => '12345',
    ])
        ->and(BusinessPostalAddress::displayLines($settings))->toBe([
            '42 Example Road',
            'Example City, Example Region, 12345',
            'Example Country',
        ])
        ->and(BusinessPostalAddress::missingRequiredSettings($settings))->toBe([]);
});

it('omits an empty address and identifies missing required parts without changing legacy address text', function () {
    expect(BusinessPostalAddress::schemaValue(['company_address' => 'Legacy full address']))->toBeNull()
        ->and(BusinessPostalAddress::displayLines(['company_address' => 'Legacy full address']))->toBe([])
        ->and(BusinessPostalAddress::missingRequiredSettings([]))->toBe([])
        ->and(BusinessPostalAddress::missingRequiredSettings(['business_address_locality' => 'Example City']))
        ->toBe(['business_address_street', 'business_address_country']);
});
