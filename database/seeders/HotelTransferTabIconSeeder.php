<?php

namespace Database\Seeders;

use App\Models\BookingFormTab;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class HotelTransferTabIconSeeder extends Seeder
{
    public const SVG_ICON = '<path d="M3 21h18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M5 21V7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M9 21v-4h6v4M9 9h1M14 9h1M9 13h1M14 13h1" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>';

    /**
     * Update the existing Hotel Transfers booking form tab to use valid inline SVG icon markup.
     */
    public function run(): void
    {
        $tab = BookingFormTab::query()->where('code', 'hotel_transfers')->first();
        if (! $tab) {
            return;
        }

        if ($tab->icon_type === 'svg' && str_contains((string) $tab->icon_data, '<')) {
            return;
        }

        $tab->forceFill([
            'icon_type' => 'svg',
            'icon_data' => self::SVG_ICON,
        ])->save();

        Cache::forget('booking_form_tabs');
    }
}
