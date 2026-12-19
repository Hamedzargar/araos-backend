<?php

namespace App\Console\Commands;

use App\Support\DigitCleanup;
use Illuminate\Console\Command;

class NormalizeDigitsCommand extends Command
{
    protected $signature = 'digits:normalize {--dry-run : Report changes without writing}';

    protected $description = 'Normalize Persian/Arabic/fullwidth digits in stored string fields to ASCII.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $result = DigitCleanup::run($dryRun);

        $this->info(sprintf(
            '%s %d row(s), %d column value(s).',
            $dryRun ? 'Would update' : 'Updated',
            $result['rows'],
            $result['columns'],
        ));

        return self::SUCCESS;
    }
}
