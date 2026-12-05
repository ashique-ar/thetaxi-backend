<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/TenantIndexDropper.php';

return new class extends Migration
{
    public function up(): void
    {
        $tableName = 'sales_performance_alert_action_events';
        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'company_id')) {
            return;
        }

        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if (in_array('company_id', $foreignKey['columns'], true)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropForeign(\Illuminate\Support\Facades\DB::getDriverName() === 'sqlite' ? $foreignKey['columns'] : $foreignKey['name']));
            }
        }
        foreach (Schema::getIndexes($tableName) as $index) {
            if (($index['primary'] ?? false) || ($index['type'] ?? null) === 'primary'
                || ! in_array('company_id', $index['columns'], true)) {
                continue;
            }
            TenantIndexDropper::drop($tableName, $index);
        }
        Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('company_id'));
    }

    public function down(): void
    {
        throw new RuntimeException('Sales alert action history cannot regain tenant company scope.');
    }
};
