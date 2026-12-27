<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * sady: در funnel_3_1 تا زدن «حضور یافت» تایمر SLA نباید فعال باشد.
     */
    public function up(): void
    {
        DB::table('lead_assignments')
            ->where('stage', 'funnel_3_1')
            ->whereNull('released_at')
            ->update([
                'deadline' => null,
                'sla_minutes' => null,
            ]);
    }

    public function down(): void
    {
        // sady: بازگردانی لازم نیست
    }
};
