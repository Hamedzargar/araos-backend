<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Unevaluated second leads become regular evaluation leads.
        DB::table('leads')
            ->where('is_second_lead', true)
            ->whereNull('second_lead_evaluated_at')
            ->update([
                'is_second_lead' => false,
                'customer_locked' => true,
                'updated_at' => now(),
            ]);

        // Evaluated second leads stay in their funnel stage and remain visible
        // in the CRM cartable as referred leads.
        $evaluated = DB::table('leads')
            ->where('is_second_lead', true)
            ->whereNotNull('second_lead_evaluated_at')
            ->get(['id', 'customer_id', 'customer_user_id', 'second_lead_evaluated_at', 'crm_referred_at', 'crm_specialist_id']);

        foreach ($evaluated as $lead) {
            $crmSpecialistId = $lead->crm_specialist_id;

            if ($crmSpecialistId === null && $lead->customer_id !== null && $lead->customer_user_id !== null) {
                $unit = DB::table('customer_user')
                    ->where('id', $lead->customer_user_id)
                    ->value('organizational_unit');

                if ($unit !== null) {
                    $crmSpecialistId = DB::table('customer_unit_crm_specialists')
                        ->where('customer_id', $lead->customer_id)
                        ->where('organization_unit', $unit)
                        ->value('admin_id');
                }
            }

            DB::table('leads')->where('id', $lead->id)->update([
                'crm_referred_at' => $lead->crm_referred_at ?? $lead->second_lead_evaluated_at,
                'crm_specialist_id' => $crmSpecialistId,
                'is_second_lead' => false,
                'updated_at' => now(),
            ]);
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['is_second_lead', 'second_lead_evaluated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('is_second_lead')->default(false);
            $table->timestamp('second_lead_evaluated_at')->nullable();
        });
    }
};
