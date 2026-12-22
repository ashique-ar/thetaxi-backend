<?php

namespace App\Console\Commands;

use App\Services\StaffPaymentLinkService;
use Illuminate\Console\Command;

class ExpireStaffPaymentLinks extends Command
{
    protected $signature = 'staff-payment-links:expire';

    protected $description = 'Expire initiated staff payment links after their payment window closes';

    public function handle(StaffPaymentLinkService $links): int
    {
        $this->info('Expired '.$links->expireDue().' staff payment link(s).');

        return self::SUCCESS;
    }
}
