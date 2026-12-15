<?php

namespace App\Providers;

use App\Support\AppSettings;
use Illuminate\Support\ServiceProvider;

class SettingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        try {
            $this->app->make(AppSettings::class)->applyToConfig();
        } catch (\Throwable) {
            // Fall back to the file config when the settings table is not ready.
        }
    }
}
