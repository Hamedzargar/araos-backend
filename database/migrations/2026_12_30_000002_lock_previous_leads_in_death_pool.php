<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * sady: لیدهای قبلی (گذاشته) که به استخر مرگ منتقل شده‌اند باید غیرقابل بازگشت باشند.
     */
    public function up(): void
    {
        DB::table('leads')
            ->whereIn('id', function ($query) {
                $query->select('previous_lead_id')
                    ->from('leads')
                    ->whereNotNull('previous_lead_id');
            })
            ->where('stage', 'death_pool')
            ->update(['death_pool_permanent' => true]);
    }

    public function down(): void
    {
        // sady: بازگردانی قفل داده‌ای لازم نیست
    }
};
