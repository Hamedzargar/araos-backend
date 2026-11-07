<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->decimal('amount', 18, 2);
            $table->string('status')->default('unused');
            $table->foreignId('coupon_budget_id')->constrained('coupon_budgets')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('invoice_id');
            $table->index('customer_id');
            $table->index('coupon_budget_id');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX coupons_code_active_unique ON coupons (code) WHERE status <> 'returned'");
        } else {
            Schema::table('coupons', function (Blueprint $table) {
                $table->unique('code');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
