<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('bookings')
            ->whereNull('created_user_id')
            ->whereNotNull('created_by_user_id')
            ->update(['created_user_id' => DB::raw('created_by_user_id')]);
    }

    public function down(): void
    {
        // Keep normalized creator IDs; resetting them could erase IDs added after this migration.
    }
};
