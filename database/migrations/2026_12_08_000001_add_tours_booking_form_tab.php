<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('booking_form_tabs')->where('code', 'tours')->exists()) {
            return;
        }

        DB::table('booking_form_tabs')->insert([
            'id' => (string) Str::uuid(),
            'code' => 'tours',
            'label' => 'Tours',
            'service_type_code' => 'tours',
            'sort_order' => (int) DB::table('booking_form_tabs')->max('sort_order') + 1,
            'enabled' => false,
            'icon_type' => 'svg',
            'icon_data' => '<path d="M15.5 1 9 4 2.5 1 0 2.25v15.5L2.5 16.5 9 19l6.5-3 2.5 1.25V1.75L15.5 1zM8 16 3 14.077V3.923L8 5.846V16zm2-.154V5.846l4-1.846v10l-4 1.846zm6-.77V5.077l1 .5v10l-1-.5z"/>',
            'metadata' => json_encode(['is_default' => false]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Preserve the tab and its admin configuration when rolling back.
    }
};
