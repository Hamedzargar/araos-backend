<?php

namespace App\Console\Commands;

use App\Actions\Inquiry\RenewExpiringInquiriesAction;
use Illuminate\Console\Command;

class RenewInquiries extends Command
{
    protected $signature = 'inquiries:renew';

    protected $description = 'Nightly: auto-generate new bundle inquiries 48 hours prior to expiration';

    public function handle(RenewExpiringInquiriesAction $action): int
    {
        $created = $action->execute();

        $this->info("Inquiries created: {$created}");

        return self::SUCCESS;
    }
}
