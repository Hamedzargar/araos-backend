<?php

namespace App\Console\Commands;

use App\Actions\Expiration\CheckPriceExpirationsAction;
use Illuminate\Console\Command;

class CheckPriceExpirations extends Command
{
    protected $signature = 'prices:check-expiration';

    protected $description = 'Daily: mark products/operations and bundles out of stock when prices are older than 45 days';

    public function handle(CheckPriceExpirationsAction $action): int
    {
        $result = $action->execute();

        $this->info('Expired products: '.$result['expired_products']);
        $this->info('Expired operations: '.$result['expired_operations']);
        $this->info('Deactivated replacement nodes: '.$result['deactivated_replacement_nodes']);

        return self::SUCCESS;
    }
}
