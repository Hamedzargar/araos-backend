<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('lead_options')
            ->where('type', 'industry')
            ->where('key', 'other')
            ->delete();
    }

    public function down(): void
    {
        $now = now();

        DB::table('lead_options')->insertOrIgnore([
            [
                'type' => 'industry',
                'key' => 'other',
                'label' => 'سایر',
                'is_active' => true,
                'sort_order' => 7,
                'score' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }
};
