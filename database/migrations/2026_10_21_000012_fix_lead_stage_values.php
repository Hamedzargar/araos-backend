<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Map the old lead stage values to the corrected lifecycle:
     *   showroom_meeting -> sale_assigned (interaction type is not a stage)
     *   invoice          -> pre_invoice
     */
    public function up(): void
    {
        DB::table('leads')->where('stage', 'showroom_meeting')->update(['stage' => 'sale_assigned']);
        DB::table('leads')->where('stage', 'invoice')->update(['stage' => 'pre_invoice']);

        DB::table('crm_sla_stages')->where('key', 'showroom_meeting')->delete();
        DB::table('crm_sla_stages')->where('key', 'invoice')->delete();
    }

    public function down(): void
    {
        DB::table('leads')->where('stage', 'sale_assigned')->update(['stage' => 'showroom_meeting']);
        DB::table('leads')->where('stage', 'pre_invoice')->update(['stage' => 'invoice']);
    }
};
