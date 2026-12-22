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

        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $database = strtolower((string) config('database.connections.'.config('database.default').'.database'));
        if ($database === 'casons' || $host === 'casons.lk' || str_ends_with($host, '.casons.lk')) {
            $this->call(CasonsContentArticlesSeeder::class);
        }

        if (strtoupper(trim((string) WebsiteSetting::getValue('default_country_code', ''))) === 'LK') {
            $this->call(SriLankaAirportsSeeder::class);
        }

        $this->call(HotelTransferLaunchSeeder::class);
    }
}
