<?php

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Actions\Crm\ActivateDueHappyCallsAction;
use App\Actions\Crm\SlaLeadAction;
use App\Enums\SupplyOrderStatus;
use App\Models\Bundle;
use App\Models\SupplyOrder;
use App\Support\ShowroomScheduleGenerator;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('leads:sla', function () {
    $moved = (new SlaLeadAction)->execute();
    $this->info("Moved {$moved} lead(s).");
})->purpose('Apply lead stage SLA rules (auto-move overdue leads).');

Schedule::command('leads:sla')->everyMinute()->withoutOverlapping();

Artisan::command('happy-calls:activate-due', function () {
    $count = (new ActivateDueHappyCallsAction)->execute();
    $this->info("Activated {$count} happy call(s).");
})->purpose('Activate delivered orders that reached their CRM evaluation delay');

Schedule::command('happy-calls:activate-due')->everyMinute()->withoutOverlapping();

Artisan::command('showroom:generate-slots', function () {
    $count = (new ShowroomScheduleGenerator)->generate();
    $this->info("Generated {$count} showroom slot(s).");
})->purpose('Generate showroom slots from the weekly template + exceptions.');

Schedule::command('showroom:generate-slots')->daily();

Artisan::command('bundles:recalculate {--id=}', function () {
    $query = Bundle::query();

    if ($id = $this->option('id')) {
        $query->whereKey($id);
    }

    $count = 0;

    $query->chunkById(100, function ($bundles) use (&$count) {
        foreach ($bundles as $bundle) {
            (new RecalculateBundlePriceAction)->execute($bundle);
            $count++;
        }
    });

    $this->info("Recalculated {$count} bundle(s).");
})->purpose('Recalculate bundle pricing (supply, sale, final price, sellable).');

Artisan::command('supply-orders:flag-overdue', function () {
    $count = SupplyOrder::query()
        ->where('is_overdue', false)
        ->whereNotNull('expected_date')
        ->where('expected_date', '<', now()->toDateString())
        ->whereNotIn('status', [SupplyOrderStatus::Delivered->value, SupplyOrderStatus::Cancelled->value])
        ->update(['is_overdue' => true]);

    $this->info("Flagged {$count} overdue supply order(s).");
})->purpose('Flag supply orders whose material ready date has passed.');

Schedule::command('supply-orders:flag-overdue')->daily();
