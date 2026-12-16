<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vehicles') || !Schema::hasColumn('vehicles', 'status')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE vehicles DROP CONSTRAINT IF EXISTS vehicles_status_check');
            DB::statement("ALTER TABLE vehicles ALTER COLUMN status TYPE VARCHAR(30) USING status::text");
            DB::statement("ALTER TABLE vehicles ALTER COLUMN status SET DEFAULT 'active'");
            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE vehicles MODIFY status VARCHAR(30) NOT NULL DEFAULT 'active'");
        }
        // SQLite stores the original enum as unconstrained VARCHAR already.
    }

    public function down(): void
    {
        if (!Schema::hasTable('vehicles') || !Schema::hasColumn('vehicles', 'status')) {
            return;
        }

        if (DB::table('vehicles')->whereIn('status', ['sold', 'owner_returned'])->exists()) {
            throw new RuntimeException('Vehicle disposition statuses cannot be rolled back while disposed vehicles remain recorded.');
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_status_check CHECK (status IN ('active', 'inactive', 'maintenance'))");
            return;
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE vehicles MODIFY status ENUM('active', 'inactive', 'maintenance') NOT NULL DEFAULT 'active'");
        }
    }
};
