<?php

namespace Database\Seeders;

use App\Models\Website\WebsiteSetting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            GatePassPermissionsSeeder::class,
            HomepageCmsContentTypeSeeder::class,
        ]);

        if (strtoupper(trim((string) WebsiteSetting::getValue('default_country_code', ''))) === 'LK') {
            $this->call(SriLankaAirportsSeeder::class);
        }
    }
}
