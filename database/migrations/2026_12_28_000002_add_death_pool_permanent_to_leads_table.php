<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * sady: لید استخر سردی که مغایرت آن تأیید و اصلاح شده به استخر مرگ دائمی
     * (غیرقابل بازگشت) منتقل می‌شود.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'death_pool_permanent')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->boolean('death_pool_permanent')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'death_pool_permanent')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('death_pool_permanent');
            });
        }
    }
};
