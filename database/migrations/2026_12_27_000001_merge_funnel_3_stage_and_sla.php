<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * sady: ادغام Funnel 3-1 و 3-2 به یک Funnel 3 واحد + یک SLA ثابت برای Funnel 3
     * و افزودن ستون ثبت یک‌باره گیت اطلاعات.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'information_gate_completed_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->timestamp('information_gate_completed_at')->nullable();
            });
        }

        // sady: لیدهایی که از گیت عبور کرده‌اند (3-2 و بعد از آن) گیت‌شان تکمیل‌شده ثبت شود
        DB::table('leads')
            ->whereIn('stage', ['funnel_3_2', 'funnel_4', 'funnel_5', 'invoiced'])
            ->whereNull('information_gate_completed_at')
            ->update(['information_gate_completed_at' => now()]);

        DB::table('leads')
            ->whereIn('stage', ['funnel_3_1', 'funnel_3_2'])
            ->update(['stage' => 'funnel_3']);

        DB::table('lead_assignments')
            ->whereIn('stage', ['funnel_3_1', 'funnel_3_2'])
            ->update(['stage' => 'funnel_3']);

        // sady: یک ردیف SLA برای Funnel 3؛ ساعت از ردیف قبلی 3-1 (یا 3-2) گرفته می‌شود
        $legacy = DB::table('crm_sla_stages')
            ->whereIn('key', ['funnel_3_1', 'funnel_3_2'])
            ->orderByRaw("CASE WHEN key = 'funnel_3_1' THEN 0 ELSE 1 END")
            ->first();

        if ($legacy) {
            $existing = DB::table('crm_sla_stages')->where('key', 'funnel_3')->first();
            if ($existing) {
                DB::table('crm_sla_stages')->where('id', $existing->id)->update([
                    'name' => 'Funnel 3',
                    'deadline_hours' => $legacy->deadline_hours,
                    'warning_percent' => $legacy->warning_percent,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('crm_sla_stages')->insert([
                    'name' => 'Funnel 3',
                    'key' => 'funnel_3',
                    'deadline_hours' => $legacy->deadline_hours,
                    'warning_percent' => $legacy->warning_percent,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } elseif (! DB::table('crm_sla_stages')->where('key', 'funnel_3')->exists()) {
            DB::table('crm_sla_stages')->insert([
                'name' => 'Funnel 3',
                'key' => 'funnel_3',
                'deadline_hours' => 24,
                'warning_percent' => 75,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('crm_sla_stages')->whereIn('key', ['funnel_3_1', 'funnel_3_2'])->delete();
    }

    public function down(): void
    {
        // sady: بازگردانی ادغام لازم نیست
    }
};
