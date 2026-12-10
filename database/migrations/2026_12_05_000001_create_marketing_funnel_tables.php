<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('customer_user_id')->nullable()->constrained('customer_user')->nullOnDelete();
            $table->string('organization_unit')->nullable();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->string('role');
            $table->string('stage')->nullable();
            $table->timestamp('assigned_at');
            $table->timestamp('released_at')->nullable();
            $table->string('released_reason')->nullable();
            $table->timestamp('deadline')->nullable();
            $table->integer('sla_minutes')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'released_at']);
            $table->index(['customer_id', 'organization_unit', 'released_at']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX lead_assignments_active_unit_unique
                ON lead_assignments (customer_id, organization_unit)
                WHERE released_at IS NULL');
        }

        Schema::create('lead_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_user_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_user_id')->constrained('customer_user')->cascadeOnDelete();
            $table->string('type');
            $table->string('number');
            $table->string('extension')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['customer_user_id', 'is_default']);
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->string('title')->nullable();
            $table->text('body');
            $table->string('context')->nullable();
            $table->foreignId('noted_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['notable_type', 'notable_id', 'created_at']);
        });

        Schema::create('lead_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('bundle_id')->nullable()->constrained('bundles')->nullOnDelete();
            $table->string('custom_name')->nullable();
            $table->foreignId('custom_photo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('status')->default('draft');
            $table->timestamps();

            $table->index(['lead_id', 'type']);
        });

        Schema::create('lead_item_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_item_id')->constrained('lead_items')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('status')->default('pending_price');
            $table->timestamps();

            $table->unique(['lead_item_id', 'product_id']);
        });

        Schema::create('data_entry_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('lead_item_id')->unique()->constrained('lead_items')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('photo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('status')->default('pending');
            $table->foreignId('assigned_to')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_entry_requests');
        Schema::dropIfExists('lead_item_components');
        Schema::dropIfExists('lead_items');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('customer_user_phones');
        Schema::dropIfExists('lead_categories');
        Schema::dropIfExists('lead_assignments');
    }
};
