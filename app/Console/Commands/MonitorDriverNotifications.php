<?php

namespace App\Console\Commands;

use App\Models\DriverAssignment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MonitorDriverNotifications extends Command
{
    private const QUEUE_ALERT_THRESHOLD = 25;

    private const STALE_AFTER_MINUTES = 2;

    private const ALERT_COOLDOWN_MINUTES = 10;

    protected $signature = 'drivers:monitor-notifications';

    protected $description = 'Alert on driver notification queue and delivery delays';

    public function handle(): int
    {
        try {
            $queueName = (string) config('services.firebase.queue', 'driver-notifications');
            $queue = Queue::connection(config('queue.default'));
            $pendingJobs = method_exists($queue, 'pendingSize')
                ? $queue->pendingSize($queueName)
                : $queue->size($queueName);
            $staleDeliveries = $this->countStaleDeliveries();
            $stuckFallbacks = $this->countStuckFallbacks();
            $failedJobs = $this->countFailedNotificationJobs();
        } catch (Throwable $exception) {
            Log::critical('Driver notification health monitor failed', [
                'error' => $exception->getMessage(),
            ]);
            $this->error('Could not inspect driver notification health. See application logs.');

            return self::FAILURE;
        }

        $issues = array_filter([
            $pendingJobs >= self::QUEUE_ALERT_THRESHOLD ? 'queue_backlog' : null,
            $staleDeliveries > 0 ? 'stale_deliveries' : null,
            $stuckFallbacks > 0 ? 'stuck_fallbacks' : null,
            $failedJobs > 0 ? 'failed_jobs' : null,
        ]);

        if ($issues !== []) {
            $alertKey = 'driver-notification-health:'.sha1(implode('|', $issues));
            if (Cache::add($alertKey, true, now()->addMinutes(self::ALERT_COOLDOWN_MINUTES))) {
                Log::critical('Driver notification delivery health alert', [
                    'issues' => array_values($issues),
                    'queue' => $queueName,
                    'pending_jobs' => $pendingJobs,
                    'stale_deliveries' => $staleDeliveries,
                    'stuck_fallbacks' => $stuckFallbacks,
                    'failed_jobs_last_10_minutes' => $failedJobs,
                ]);
            }

            $this->warn('Driver notification delivery needs attention; see application logs.');

            return self::SUCCESS;
        }

        $this->info('Driver notification queue and delivery are healthy.');

        return self::SUCCESS;
    }

    private function countStaleDeliveries(): int
    {
        if (! Schema::hasTable('driver_assignment_notifications')) {
            return 0;
        }

        $cutoff = now()->subMinutes(self::STALE_AFTER_MINUTES);

        $query = DB::table('driver_assignment_notifications as notifications')
            ->join('driver_assignments as assignments', 'assignments.id', '=', 'notifications.assignment_id')
            ->whereIn('assignments.status', ['active', 'pending_approval', 'approved', 'confirmed'])
            ->where(function ($query) use ($cutoff): void {
                $query->where(function ($query) use ($cutoff): void {
                    $query->whereNull('notifications.delivered_at')
                        ->whereNull('notifications.acknowledged_at')
                        ->where('notifications.created_at', '<=', $cutoff);
                })->orWhere(function ($query) use ($cutoff): void {
                    $query->whereNotNull('notifications.delivered_at')
                        ->whereNull('notifications.acknowledged_at')
                        ->whereNotNull('notifications.meta->dispatch_generation')
                        ->where('notifications.delivered_at', '<=', $cutoff);
                });
            });

        $this->excludeNonActionableAssignments($query);

        return $query->count();
    }

    private function countStuckFallbacks(): int
    {
        if (! Schema::hasTable('driver_assignment_notifications')) {
            return 0;
        }

        $query = DB::table('driver_assignment_notifications as notifications')
            ->join('driver_assignments as assignments', 'assignments.id', '=', 'notifications.assignment_id')
            ->whereIn('assignments.status', ['active', 'pending_approval', 'approved', 'confirmed'])
            ->whereNull('notifications.acknowledged_at')
            ->whereNull('notifications.fallback_checked_at')
            ->where('notifications.fallback_due_at', '<=', now()->subMinutes(self::STALE_AFTER_MINUTES));

        $this->excludeNonActionableAssignments($query);

        return $query->count();
    }

    /** Keep health counts scoped to assignments that are still actionable. */
    private function excludeNonActionableAssignments($query): void
    {
        // Fallback processing treats an assignment past its response deadline
        // as expired. Keep the health monitor consistent so old, unanswered
        // notifications for expired assignments do not remain stale forever.
        $query->where(function ($query): void {
            $query->whereNull('assignments.assigned_to')
                ->orWhere('assignments.assigned_to', '>', now());
        });

        if (Schema::hasTable('bookings')) {
            $query->whereNotExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('bookings as notification_bookings')
                    ->whereColumn('notification_bookings.id', 'assignments.booking_id')
                    ->whereIn('notification_bookings.status', DriverAssignment::TERMINAL_BOOKING_STATUSES);
            });
        }

        if (Schema::hasTable('booking_items') && Schema::hasColumn('driver_assignments', 'booking_item_id')) {
            $query->whereNotExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('booking_items as notification_items')
                    ->whereColumn('notification_items.id', 'assignments.booking_item_id')
                    ->whereIn('notification_items.status', DriverAssignment::TERMINAL_ITEM_STATUSES);
            });
        }
    }

    private function countFailedNotificationJobs(): int
    {
        $table = (string) config('queue.failed.table', 'failed_jobs');
        if (! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)
            ->where('failed_at', '>=', now()->subMinutes(10))
            ->where(function ($query): void {
                $query->where('payload', 'like', '%SendAssignmentNotificationJob%')
                    ->orWhere('payload', 'like', '%SendDriverAssignmentFallbackSmsJob%');
            })
            ->count();
    }
}
