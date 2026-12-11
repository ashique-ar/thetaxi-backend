<?php

namespace Database\Seeders;

use App\Models\Airport;
use App\Models\Website\WebsiteSetting;
use App\Support\InstallationCacheKey;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SriLankaAirportsSeeder extends Seeder
{
    /**
     * Seed the main civil airports used for passenger transfers in Sri Lanka.
     *
     * Airport names and IATA codes follow Sri Lanka's Airport and Aviation
     * Services / Civil Aviation Authority publications. Coordinates use the
     * aerodrome reference point (ARP) in the published Sri Lanka AIP.
     *
     * @see https://www.parliament.lk/uploads/documents/paperspresented/1763619761052907.pdf
     * @see https://www.airport.lk/aasl/AIM/AIP/Eurocontrol/SRI%20LANKA/2025-04-17-DOUBLE%20AIRAC/html/eAIP/EN-AD-2.VCBI-en-EN.html
     */
    public function run(): void
    {
        $countryCode = strtoupper(trim((string) WebsiteSetting::getValue('default_country_code', '')));

        if ($countryCode !== 'LK') {
            $this->command?->info('Skipped Sri Lanka airports: set Website Settings > Default Country to LK first.');

            return;
        }

        $airports = [
            [
                'name' => 'Bandaranaike International Airport',
                'code' => 'CMB',
                'city' => 'Katunayake',
                'latitude' => 7.180278,
                'longitude' => 79.885278,
                'is_default' => true,
                'sort_order' => 10,
            ],
            [
                'name' => 'Mattala Rajapaksa International Airport',
                'code' => 'HRI',
                'city' => 'Hambantota',
                'latitude' => 6.284467,
                'longitude' => 81.124128,
                'is_default' => false,
                'sort_order' => 20,
            ],
            [
                'name' => 'Jaffna International Airport',
                'code' => 'JAF',
                'city' => 'Jaffna',
                'latitude' => 9.792222,
                'longitude' => 80.070000,
                'is_default' => false,
                'sort_order' => 30,
            ],
            [
                'name' => 'Batticaloa International Airport',
                'code' => 'BTC',
                'city' => 'Batticaloa',
                'latitude' => 7.705094,
                'longitude' => 81.677122,
                'is_default' => false,
                'sort_order' => 40,
            ],
            [
                'name' => 'Colombo International Airport Ratmalana',
                'code' => 'RML',
                'city' => 'Colombo',
                'latitude' => 6.823056,
                'longitude' => 79.885000,
                'is_default' => false,
                'sort_order' => 50,
            ],
        ];

        DB::transaction(function () use ($airports): void {
            foreach ($airports as $airportData) {
                $airport = Airport::withTrashed()->updateOrCreate(
                    ['code' => $airportData['code']],
                    array_merge($airportData, [
                        'country' => 'Sri Lanka',
                        'is_active' => true,
                    ])
                );

                if ($airport->trashed()) {
                    $airport->restore();
                }
            }
        });

        $versionKey = InstallationCacheKey::make('ref.airports.v');
        Cache::put($versionKey, ((int) Cache::get($versionKey, 0)) + 1, 86400);

        $this->command?->info('Sri Lanka airport records are ready (CMB, HRI, JAF, BTC, RML).');
    }
}
