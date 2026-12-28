<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('happy_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->unique()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('customer_user_id')->nullable()->constrained('customer_user')->nullOnDelete();
            $table->string('organization_unit')->nullable();
            $table->foreignId('crm_specialist_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('happy_calls');
    }

    protected function backfill(): void
    {
        $invoices = DB::table('invoices')
            ->whereExists(fn ($q) => $q
                ->select(DB::raw(1))
                ->from('customer_deliveries')
                ->whereColumn('customer_deliveries.invoice_id', 'invoices.id'))
            ->get(['id', 'customer_id', 'customer_user_id', 'lead_id']);

        foreach ($invoices as $invoice) {
            $customerUserId = $invoice->customer_user_id;
            $unit = $customerUserId
                ? DB::table('customer_user')->where('id', $customerUserId)->value('organizational_unit')
                : null;

            if ($unit === null && $invoice->lead_id !== null) {
                $leadCustomerUserId = DB::table('leads')->where('id', $invoice->lead_id)->value('customer_user_id');

                if ($leadCustomerUserId !== null) {
                    $customerUserId ??= $leadCustomerUserId;
                    $unit = DB::table('customer_user')->where('id', $leadCustomerUserId)->value('organizational_unit');
                }
            }

            $specialistId = null;
            $assignedBy = null;
            $assignedAt = null;

            if ($invoice->customer_id !== null && $unit !== null) {
                $binding = DB::table('customer_unit_crm_specialists')
                    ->where('customer_id', $invoice->customer_id)
                    ->where('organization_unit', $unit)
                    ->first();

                if ($binding && $binding->admin_id) {
                    $adminActive = DB::table('admins')
                        ->where('id', $binding->admin_id)
                        ->where('is_active', true)
                        ->exists();

                    $hasRole = DB::table('model_has_roles')
                        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                        ->where('model_has_roles.model_id', $binding->admin_id)
                        ->where('model_has_roles.model_type', 'App\\Models\\Admin')
                        ->whereNull('model_has_roles.team_id')
                        ->where('roles.name', 'crm-specialist')
                        ->where('roles.guard_name', 'admin-api')
                        ->exists();

                    if ($adminActive && $hasRole) {
                        $specialistId = $binding->admin_id;
                        $assignedBy = $binding->assigned_by;
                        $assignedAt = $binding->assigned_at ?? now();
                    }
                }
            }

            DB::table('happy_calls')->insertOrIgnore([
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'customer_user_id' => $customerUserId,
                'organization_unit' => $unit,
                'crm_specialist_id' => $specialistId,
                'assigned_by' => $assignedBy,
                'assigned_at' => $assignedAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
