<?php

use App\Support\DigitCleanup;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        DigitCleanup::run();
    }

    public function down(): void
    {
        // Irreversible: digit normalization is lossy.
    }
};
