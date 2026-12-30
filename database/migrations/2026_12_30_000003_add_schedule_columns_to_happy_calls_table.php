<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * sady: زمان‌بندی ورود هپی‌کال به صف ارزیابی CRM بعد از تحویل سفارش.
     */
    public function up(): void
    {
        Schema::table('happy_calls', function (Blueprint $table) {
            $table->timestamp('available_at')->nullable()->after('assigned_at');
            $table->timestamp('notified_at')->nullable()->after('available_at');
        });

        // sady: رکوردهای قبلی بلافاصله در دسترس و نوتیف‌شده در نظر گرفته می‌شوند
        DB::table('happy_calls')
            ->whereNull('available_at')
            ->update([
                'available_at' => DB::raw('created_at'),
                'notified_at' => DB::raw('created_at'),
            ]);
    }

    public function down(): void
    {
        Schema::table('happy_calls', function (Blueprint $table) {
            $table->dropColumn(['available_at', 'notified_at']);
        });
    }
};
