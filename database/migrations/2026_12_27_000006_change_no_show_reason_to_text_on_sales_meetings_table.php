<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE sales_meetings ALTER COLUMN no_show_reason TYPE text');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sales_meetings ALTER COLUMN no_show_reason TYPE varchar(255) USING left(no_show_reason, 255)');
    }
};
