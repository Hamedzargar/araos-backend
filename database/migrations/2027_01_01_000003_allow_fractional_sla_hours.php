<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Allow fractional SLA hour/minute values (e.g. 0.1 h = 6 min, 0.01 h = 36 s)
     * so SLA timers can be tested without waiting full hours.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE crm_sla_stages ALTER COLUMN deadline_hours TYPE numeric(10, 4) USING deadline_hours::numeric(10, 4)');
        DB::statement('ALTER TABLE crm_sla_stages ALTER COLUMN deadline_hours SET DEFAULT 24');

        DB::statement('ALTER TABLE leads ALTER COLUMN revive_sla_hours TYPE numeric(10, 4) USING revive_sla_hours::numeric(10, 4)');

        DB::statement('ALTER TABLE lead_assignments ALTER COLUMN sla_minutes TYPE numeric(10, 2) USING sla_minutes::numeric(10, 2)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE crm_sla_stages ALTER COLUMN deadline_hours TYPE integer USING round(deadline_hours)::integer');
        DB::statement('ALTER TABLE crm_sla_stages ALTER COLUMN deadline_hours SET DEFAULT 24');

        DB::statement('ALTER TABLE leads ALTER COLUMN revive_sla_hours TYPE integer USING round(revive_sla_hours)::integer');

        DB::statement('ALTER TABLE lead_assignments ALTER COLUMN sla_minutes TYPE integer USING round(sla_minutes)::integer');
    }
};
