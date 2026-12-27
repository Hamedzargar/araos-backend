<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * sady: حذف مراحل بدون چرخه زمانی/SLA از تنظیمات و پاک کردن مهلت تخصیص‌های آن‌ها.
     */
    public function up(): void
    {
        $keys = [
            'lead',
            'cold_pool',
            'death_pool',
            'cancelled',
            'invoiced',
            'funnel_5',
        ];

        DB::table('crm_sla_stages')->whereIn('key', $keys)->delete();

        DB::table('lead_assignments')
            ->whereIn('stage', $keys)
            ->update([
                'deadline' => null,
                'sla_minutes' => null,
            ]);
    }

    public function down(): void
    {
        // sady: بازگردانی مراحل حذف‌شده لازم نیست
    }
};
