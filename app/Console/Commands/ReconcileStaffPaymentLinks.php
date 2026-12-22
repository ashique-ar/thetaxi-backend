<?php

namespace App\Console\Commands;

use App\Services\StaffPaymentLinkService;
use Illuminate\Console\Command;

class ReconcileStaffPaymentLinks extends Command
{
    protected $signature = 'staff-payment-links:reconcile {--limit=20 : Maximum links to check in this run}';

    protected $description = 'Reconcile staff payment link statuses with WebXPay transaction retrieval';

    public function handle(StaffPaymentLinkService $links): int
    {
        $result = $links->reconcileDue((int) $this->option('limit'));
        if (! $result['configured']) {
            $this->warn('WebXPay Merchant API credentials are not configured. No transaction checks were made.');

            return self::SUCCESS;
        }

        $this->info("Checked {$result['checked']} staff payment link(s), updated {$result['updated']} status(es).");

        return self::SUCCESS;
    }
}
