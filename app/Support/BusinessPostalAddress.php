<?php

namespace App\Support;

final class BusinessPostalAddress
{
    private const REQUIRED_SETTINGS = [
        'business_address_street' => 'streetAddress',
        'business_address_locality' => 'addressLocality',
        'business_address_country' => 'addressCountry',
    ];

    private const OPTIONAL_SETTINGS = [
        'business_address_region' => 'addressRegion',
        'business_address_postal_code' => 'postalCode',
    ];

    public static function missingRequiredSettings(array $settings): array
    {
        $hasAnyAddressValue = false;
        foreach (array_merge(array_keys(self::REQUIRED_SETTINGS), array_keys(self::OPTIONAL_SETTINGS)) as $key) {
            if (self::value($settings[$key] ?? null) !== '') {
                $hasAnyAddressValue = true;
                break;
            }
        }

        if (! $hasAnyAddressValue) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::REQUIRED_SETTINGS),
            static fn (string $key): bool => self::value($settings[$key] ?? null) === '',
        ));
    }

    public static function schemaValue(array $settings): ?array
    {
        if (self::missingRequiredSettings($settings) !== []) {
            return null;
        }

        $address = ['@type' => 'PostalAddress'];
        foreach (self::REQUIRED_SETTINGS + self::OPTIONAL_SETTINGS as $settingKey => $schemaKey) {
            $value = self::value($settings[$settingKey] ?? null);
            if ($value !== '') {
                $address[$schemaKey] = $value;
            }
        }

        return count($address) === 1 ? null : $address;
    }

    public static function displayLines(array $settings): array
    {
        $address = self::schemaValue($settings);
        if ($address === null) {
            return [];
        }

        $locality = implode(', ', array_filter([
            $address['addressLocality'] ?? '',
            $address['addressRegion'] ?? '',
            $address['postalCode'] ?? '',
        ]));

        return array_values(array_filter([
            $address['streetAddress'] ?? '',
            $locality,
            $address['addressCountry'] ?? '',
        ]));
    }

    private static function value(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
