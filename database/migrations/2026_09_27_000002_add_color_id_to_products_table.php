<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relate products (variations) to the new colors lookup, migrating the
     * legacy `app_settings.colors` JSON array and any `metadata->color`
     * variation values into real foreign keys.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('color_id')->nullable()->after('parent_id')
                ->constrained('colors')->nullOnDelete();
        });

        $this->migrateLegacyColors();
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('color_id');
        });
    }

    /**
     * Move the JSON color list into the colors table, then map every
     * variation's legacy `metadata->color` name to its new color_id.
     */
    protected function migrateLegacyColors(): void
    {
        $setting = DB::table('app_settings')->where('key', 'colors')->first();

        if (! $setting || ! is_string($setting->value)) {
            return;
        }

        $colors = json_decode($setting->value, true);

        if (! is_array($colors)) {
            return;
        }

        $nameToId = [];

        foreach ($colors as $color) {
            $name = $color['name'] ?? null;

            if (! $name || isset($nameToId[$name])) {
                continue;
            }

            $nameToId[$name] = DB::table('colors')->insertGetId([
                'name' => $name,
                'hex' => $color['hex'] ?? '#000000',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if ($nameToId === []) {
            return;
        }

        $products = DB::table('products')->whereNotNull('metadata')->get(['id', 'metadata']);

        foreach ($products as $product) {
            $metadata = json_decode($product->metadata, true);

            if (! is_array($metadata) || empty($metadata['color'])) {
                continue;
            }

            $colorId = $nameToId[$metadata['color']] ?? null;

            unset($metadata['color']);

            DB::table('products')->where('id', $product->id)->update([
                'color_id' => $colorId,
                'metadata' => $metadata === [] ? null : json_encode($metadata),
            ]);
        }

        DB::table('app_settings')->where('key', 'colors')->delete();
    }
};
