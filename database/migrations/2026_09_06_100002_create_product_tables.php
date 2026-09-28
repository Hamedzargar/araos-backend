<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            $table->enum('product_type', ['general', 'printed', 'branding'])->default('general');

            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku')->nullable()->unique();
            $table->text('short_description')->nullable();
            $table->longText('long_description')->nullable();

            $table->decimal('weight', 12, 4)->nullable();
            $table->decimal('length', 12, 4)->nullable();
            $table->decimal('width', 12, 4)->nullable();
            $table->decimal('height', 12, 4)->nullable();

            $table->foreignId('parent_id')->nullable()->constrained('products')->nullOnDelete();

            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->boolean('is_customizable')->default(false);

            $table->jsonb('metadata')->nullable();

            $table->timestamp('last_price_updated_at')->nullable();
            $table->timestamp('expiration_date')->nullable();

            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();

            $table->string('material')->nullable();
            $table->foreignId('material_uom_id')->nullable()->constrained('unit_of_measures');
            $table->boolean('has_fixed_size')->default(false);
            $table->enum('size_type', ['boxed', 'unboxed'])->nullable();
            $table->decimal('box_length', 12, 4)->nullable();
            $table->decimal('box_width', 12, 4)->nullable();
            $table->decimal('box_height', 12, 4)->nullable();
            $table->text('storage_info')->nullable();
            $table->boolean('has_expiration')->default(false);
            $table->boolean('needs_serial')->default(false);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'is_archived']);
        });

        Schema::create('product_supplier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->boolean('inquiries_enabled')->default(true);
            $table->string('supplier_sku')->nullable();
            $table->decimal('last_quoted_price', 14, 2)->nullable();
            $table->timestamp('last_quoted_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'supplier_id']);
        });

        Schema::create('product_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('product_badges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        Schema::create('product_product_tag', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_tag_id')->constrained('product_tags')->cascadeOnDelete();
            $table->primary(['product_id', 'product_tag_id']);
        });

        Schema::create('product_product_badge', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_badge_id')->constrained('product_badges')->cascadeOnDelete();
            $table->primary(['product_id', 'product_badge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_product_badge');
        Schema::dropIfExists('product_product_tag');
        Schema::dropIfExists('product_badges');
        Schema::dropIfExists('product_tags');
        Schema::dropIfExists('product_supplier');
        Schema::dropIfExists('products');
    }
};
