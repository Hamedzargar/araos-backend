<?php

use App\Support\AppSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('app_settings')
            ->where('group', 'pricing')
            ->where('key', 'sale_method_rates')
            ->first();

        if (! $row) {
            return;
        }

        $value = json_decode((string) $row->value, true);

        if (! is_array($value) || $value === [] || array_is_list($value)) {
            return;
        }

        $labels = [
            'online' => 'اینترنتی',
            'broker' => 'واسطه',
            'internal' => 'داخلی',
        ];

        $converted = [];

        foreach ($value as $key => $rate) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $converted[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
                'rate' => (float) $rate,
            ];
        }

        if ($converted === []) {
            return;
        }

        DB::table('app_settings')
            ->where('id', $row->id)
            ->update([
                'value' => json_encode($converted, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

        Cache::forget(AppSettings::CACHE_KEY);
    }

    public function down(): void
    {
        // Irreversible: the list shape carries labels the legacy map cannot.
    }
};
