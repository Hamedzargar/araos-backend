<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('lead_options')->where('type', 'phone_type')->delete();
    }

    public function down(): void
    {
        $now = now();

        DB::table('lead_options')->insertOrIgnore([
            ['type' => 'phone_type', 'key' => 'phone', 'label' => 'همراه', 'is_active' => true, 'sort_order' => 1, 'score' => null, 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'phone_type', 'key' => 'fixed', 'label' => 'ثابت', 'is_active' => true, 'sort_order' => 2, 'score' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }
};
