<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PrunePerformanceTelemetry extends Command
{
    protected $signature = 'performance:prune-telemetry {--days=30}';

    protected $description = 'Remove performance telemetry older than the retention period';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 365],
        ]);

        if ($days === false) {
            $this->error('Retention days must be between 1 and 365.');
            return self::INVALID;
        }

        if (!Schema::hasTable('performance_telemetry_minutes')) {
            $this->info('Performance telemetry table is not installed.');
            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days)->startOfMinute()->timestamp;
        $deleted = DB::table('performance_telemetry_minutes')
            ->where('minute_bucket', '<', $cutoff)
            ->delete();

        $this->info("Removed {$deleted} old performance telemetry rows.");

        return self::SUCCESS;
    }
}
