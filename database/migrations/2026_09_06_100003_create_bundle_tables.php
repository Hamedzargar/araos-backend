<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bundle_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->foreignId('parent_id')->nullable()->constrained('bundle_categories')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bundle_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('bundle_badges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        Schema::create('bundles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->text('short_description')->nullable();
            $table->longText('long_description')->nullable();

            $table->enum('bundle_type', ['odm', 'oem'])->default('odm');
            $table->text('site_description')->nullable();
            $table->text('sale_description')->nullable();
            $table->text('brief_description')->nullable();
            $table->jsonb('moq')->nullable();

            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->boolean('is_sellable')->default(false);

            $table->unsignedInteger('minimum_order_quantity')->default(1);
            $table->unsignedInteger('unit_packing_time_min')->nullable();

            // Operation / completion
            $table->unsignedInteger('assemble_time')->nullable(); // minutes
            $table->decimal('extra_fees', 8, 2)->nullable(); // percentage
            $table->text('operation_description')->nullable();

            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('supply_price_dollar', 14, 2)->nullable();
            $table->decimal('sale_price', 14, 2)->nullable();
            $table->decimal('sale_price_dollar', 14, 2)->nullable();
            $table->decimal('bundle_price', 14, 2)->nullable();
            $table->decimal('bundle_price_dollar', 14, 2)->nullable();
            $table->decimal('profit_margin', 8, 2)->nullable();
            $table->timestamp('price_computed_at')->nullable();

            $table->foreignId('bundle_category_id')->nullable()->constrained('bundle_categories')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'is_archived']);
        });

        DB::statement('CREATE UNIQUE INDEX bundles_slug_unique ON bundles (slug) WHERE deleted_at IS NULL');

        Schema::create('bundle_bundle_tag', function (Blueprint $table) {
            $table->foreignId('bundle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bundle_tag_id')->constrained('bundle_tags')->cascadeOnDelete();
            $table->primary(['bundle_id', 'bundle_tag_id']);
        });

        Schema::create('bundle_bundle_badge', function (Blueprint $table) {
            $table->foreignId('bundle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bundle_badge_id')->constrained('bundle_badges')->cascadeOnDelete();
            $table->primary(['bundle_id', 'bundle_badge_id']);
        });

        Schema::create('bundle_bom_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained('bundles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('bundle_bom_items')->cascadeOnDelete();
            $table->decimal('quantity', 12, 4)->default(1);
            $table->enum('check_mode', ['normal', 'mandatory'])->default('normal');
            $table->boolean('is_changeable')->default(true);
            $table->enum('change_type', ['alternative', 'custom_design'])->nullable();
            $table->jsonb('alternatives')->nullable();
            $table->timestamps();

            $table->index(['bundle_id', 'parent_id']);
        });

        Schema::create('bundle_brandings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained('bundles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('width', 12, 4)->nullable();
            $table->decimal('height', 12, 4)->nullable();
            $table->foreignId('mockup_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bundle_brandings');
        Schema::dropIfExists('bundle_bom_items');
        Schema::dropIfExists('bundle_bundle_badge');
        Schema::dropIfExists('bundle_bundle_tag');
        Schema::dropIfExists('bundles');
        Schema::dropIfExists('bundle_badges');
        Schema::dropIfExists('bundle_tags');
        Schema::dropIfExists('bundle_categories');
    }
};
