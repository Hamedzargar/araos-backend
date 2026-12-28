<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * sady: فست‌ترک مرحله «حضور یافت» ندارد؛ تایمر SLA باید از لحظه دریافت لید
     * توسط کارشناس فروش فعال باشد. تخصیص‌های فعال موجود را فعال می‌کنیم.
     */
    public function up(): void
    {
        $hours = DB::table('crm_sla_stages')->where('key', 'funnel_3')->value('deadline_hours');

        if ($hours === null) {
            return;
        }

        $hours = (int) $hours;
        $now = now()->utc();

        $assignmentIds = DB::table('lead_assignments')
            ->join('leads', 'leads.id', '=', 'lead_assignments.lead_id')
            ->where('leads.stage', 'funnel_3')
            ->where('leads.connection_type', 'fast_track')
            ->whereNull('leads.deleted_at')
            ->whereNull('lead_assignments.released_at')
            ->whereNull('lead_assignments.deadline')
            ->pluck('lead_assignments.id');

        foreach ($assignmentIds as $assignmentId) {
            DB::table('lead_assignments')
                ->where('id', $assignmentId)
                ->update([
                    'assigned_at' => $now->format('Y-m-d H:i:s'),
                    'deadline' => $now->copy()->addHours($hours)->format('Y-m-d H:i:s'),
                    'sla_minutes' => $hours * 60,
                ]);
        }

        $leads = DB::table('leads')
            ->join('customer_user', 'customer_user.id', '=', 'leads.customer_user_id')
            ->where('leads.stage', 'funnel_3')
            ->where('leads.connection_type', 'fast_track')
            ->whereNull('leads.deleted_at')
            ->whereNotNull('leads.admin_id')
            ->whereNotNull('customer_user.organizational_unit')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('lead_assignments')
                    ->whereColumn('lead_assignments.lead_id', 'leads.id')
                    ->whereNull('lead_assignments.released_at');
            })
            ->select([
                'leads.id',
                'leads.customer_id',
                'leads.customer_user_id',
                'leads.admin_id',
                'customer_user.organizational_unit',
            ])
            ->get();

        foreach ($leads as $lead) {
            DB::table('lead_assignments')->insert([
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'organization_unit' => $lead->organizational_unit,
                'admin_id' => $lead->admin_id,
                'role' => 'negotiator',
                'stage' => 'funnel_3',
                'assigned_at' => $now->format('Y-m-d H:i:s'),
                'deadline' => $now->copy()->addHours($hours)->format('Y-m-d H:i:s'),
                'sla_minutes' => $hours * 60,
            ]);
        }
    }

    public function down(): void
    {
        // sady: تایمرهای فعال‌شده برای فست‌ترک معتبر هستند و در rollback پاک نمی‌شوند.
    }
};
