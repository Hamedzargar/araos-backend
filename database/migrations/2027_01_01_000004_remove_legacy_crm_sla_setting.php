<?php

use App\Support\AppSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Remove the legacy unused `crm.sla` app setting; SLA hours now live in
     * `crm_sla_stages` and are managed via /admin/crm/settings/sla-stages.
     */
    public function up(): void
    {
        DB::table('app_settings')
            ->where('group', 'crm')
            ->where('key', 'sla')
            ->delete();

        Cache::forget(AppSettings::CACHE_KEY);
    }

    public function down(): void
    {
        // Legacy setting is intentionally not restored.
    }
};
