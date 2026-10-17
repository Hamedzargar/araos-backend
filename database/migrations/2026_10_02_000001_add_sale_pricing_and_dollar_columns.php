<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sale-side pricing + dollar-based pricing.
     *
     * Dollar is the calculation source; toman columns remember the last price a
     * human entered. Existing toman values are backfilled into dollars using the
     * current rate.
     */
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->decimal('sale_price_toman', 14, 2)->nullable()->after('currency');
            $table->decimal('sale_price_dollar', 14, 2)->nullable()->after('sale_price_toman');
            $table->timestamp('sale_price_set_at')->nullable()->after('sale_price_dollar');
            $table->foreignId('sale_price_set_by')->nullable()->after('sale_price_set_at')
                ->constrained('admins')->nullOnDelete();
        });

        Schema::table('supplier_quotes', function (Blueprint $table) {
            $table->decimal('offered_price_dollar', 14, 2)->nullable()->after('offered_price');
        });

        Schema::table('product_supplier', function (Blueprint $table) {
            $table->decimal('last_quoted_price_dollar', 14, 2)->nullable()->after('last_quoted_price');
        });

        Schema::table('bundles', function (Blueprint $table) {
            $table->decimal('supply_price_dollar', 14, 2)->nullable()->after('price');
            $table->decimal('sale_price', 14, 2)->nullable()->after('supply_price_dollar');
            $table->decimal('sale_price_dollar', 14, 2)->nullable()->after('sale_price');
            $table->decimal('bundle_price', 14, 2)->nullable()->after('sale_price_dollar');
            $table->decimal('bundle_price_dollar', 14, 2)->nullable()->after('bundle_price');
            $table->decimal('profit_margin', 8, 2)->nullable()->after('bundle_price_dollar');
        });

        $rate = (float) config('pricing.dollar_to_toman');

        if ($rate > 0) {
            DB::table('supplier_quotes')
                ->whereNotNull('offered_price')
                ->update(['offered_price_dollar' => DB::raw('ROUND(offered_price / '.$rate.', 2)')]);

            DB::table('product_supplier')
                ->whereNotNull('last_quoted_price')
                ->update(['last_quoted_price_dollar' => DB::raw('ROUND(last_quoted_price / '.$rate.', 2)')]);
        }
    }

    public function down(): void
    {
        Schema::table('bundles', function (Blueprint $table) {
            $table->dropColumn(['supply_price_dollar', 'sale_price', 'sale_price_dollar', 'bundle_price', 'bundle_price_dollar', 'profit_margin']);
        });

        Schema::table('product_supplier', function (Blueprint $table) {
            $table->dropColumn('last_quoted_price_dollar');
        });

        Schema::table('supplier_quotes', function (Blueprint $table) {
            $table->dropColumn('offered_price_dollar');
        });

        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sale_price_set_by');
            $table->dropColumn(['sale_price_toman', 'sale_price_dollar', 'sale_price_set_at']);
        });
    }
};
