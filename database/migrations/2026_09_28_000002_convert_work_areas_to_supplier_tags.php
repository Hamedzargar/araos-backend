<?php

use App\Support\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Work areas become a non-hierarchical, supplier-only taxonomy modelled
     * after product tags: just name + slug. Hierarchy (main_areas/sub_areas)
     * and description are removed.
     */
    public function up(): void
    {
        Schema::table('work_areas', function (Blueprint $table) {
            $table->string('slug')->nullable()->after('name');
        });

        foreach (DB::table('work_areas')->orderBy('id')->get() as $area) {
            $base = Str::slug($area->name) ?: 'work-area';

            DB::table('work_areas')
                ->where('id', $area->id)
                ->update(['slug' => Slug::unique($base, 'work_areas', 'slug', $area->id)]);
        }

        DB::statement('ALTER TABLE work_areas ALTER COLUMN slug SET NOT NULL');

        Schema::table('work_areas', function (Blueprint $table) {
            $table->unique('slug');
            $table->dropColumn(['description', 'main_areas', 'sub_areas']);
        });
    }

    public function down(): void
    {
        Schema::table('work_areas', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->jsonb('main_areas')->nullable();
            $table->jsonb('sub_areas')->nullable();

            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
