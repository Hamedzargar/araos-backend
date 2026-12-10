<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Lead stage values -> funnel stages.
        $stageMap = [
            'base_pool' => 'funnel_1_1',
            'assigned_to_admin' => 'funnel_2_1',
            'reached_to_sale' => 'funnel_2_2',
            'sale_assigned' => 'funnel_3_1',
            'sale_manager' => 'funnel_3_2',
            'pre_invoice' => 'funnel_5',
        ];

        foreach ($stageMap as $old => $new) {
            DB::table('leads')->where('stage', $old)->update(['stage' => $new]);
        }

        // 2. Organizational unit values.
        DB::table('customer_user')->where('organizational_unit', 'marketing_pr')->update(['organizational_unit' => 'marketing']);
        DB::table('customer_user')->where('organizational_unit', 'procurement_other')->update(['organizational_unit' => 'procurement']);

        // 3. Lead notes -> shared notes.
        if (Schema::hasTable('lead_notes')) {
            DB::table('lead_notes')->orderBy('id')->chunk(500, function ($rows) use ($stageMap) {
                $insert = [];
                foreach ($rows as $row) {
                    $insert[] = [
                        'notable_type' => 'App\\Models\\Lead',
                        'notable_id' => $row->lead_id,
                        'title' => $row->title,
                        'body' => $row->body,
                        'context' => $stageMap[$row->lead_stage] ?? $row->lead_stage,
                        'noted_by' => $row->noted_by,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ];
                }
                if ($insert !== []) {
                    DB::table('notes')->insert($insert);
                }
            });
            Schema::dropIfExists('lead_notes');
        }

        // 4. Customer notes -> shared notes.
        if (Schema::hasTable('customer_notes')) {
            DB::table('customer_notes')->orderBy('id')->chunk(500, function ($rows) {
                $insert = [];
                foreach ($rows as $row) {
                    $insert[] = [
                        'notable_type' => 'App\\Models\\Customer',
                        'notable_id' => $row->customer_id,
                        'title' => null,
                        'body' => $row->body,
                        'context' => null,
                        'noted_by' => $row->created_by,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ];
                }
                if ($insert !== []) {
                    DB::table('notes')->insert($insert);
                }
            });
            Schema::dropIfExists('customer_notes');
        }

        // 5. Lead bundles -> lead items.
        if (Schema::hasTable('lead_bundles')) {
            DB::table('lead_bundles')->orderBy('id')->chunk(500, function ($rows) {
                $insert = [];
                foreach ($rows as $row) {
                    $insert[] = [
                        'lead_id' => $row->lead_id,
                        'type' => 'bundle',
                        'bundle_id' => $row->bundle_id,
                        'quantity' => $row->quantity,
                        'status' => 'draft',
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ];
                }
                if ($insert !== []) {
                    DB::table('lead_items')->insert($insert);
                }
            });
            Schema::dropIfExists('lead_bundles');
        }

        // 6. Backfill assignments from existing admin_id (best-effort).
        $leads = DB::table('leads')->whereNotNull('admin_id')->orderByDesc('id')->get();
        $seen = [];

        foreach ($leads as $lead) {
            $unit = DB::table('customer_user')->where('id', $lead->customer_user_id)->value('organizational_unit');
            $key = $lead->customer_id.'|'.$unit;
            $isActive = ! isset($seen[$key]);
            $seen[$key] = true;

            $role = in_array($lead->stage, ['lead', 'funnel_1_1', 'funnel_2_1', 'funnel_2_2'], true)
                ? 'prospector'
                : 'negotiator';

            DB::table('lead_assignments')->insert([
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'organization_unit' => $unit,
                'admin_id' => $lead->admin_id,
                'role' => $role,
                'stage' => $lead->stage,
                'assigned_at' => $lead->entered_stage_at ?? $lead->created_at ?? now(),
                'released_at' => $isActive ? null : now(),
                'released_reason' => $isActive ? null : 'migration',
                'deadline' => null,
                'sla_minutes' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Data migrations are not reversible.
    }
};
