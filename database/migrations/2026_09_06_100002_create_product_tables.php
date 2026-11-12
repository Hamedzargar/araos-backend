<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            $table->enum('product_type', ['general', 'printed'])->default('general');

            $table->string('name');
            $table->string('slug');
            $table->string('sku')->nullable()->unique();
            $table->text('short_description')->nullable();
            $table->longText('long_description')->nullable();

            $table->decimal('weight', 12, 4)->nullable();
            $table->decimal('length', 12, 4)->nullable();
            $table->decimal('width', 12, 4)->nullable();
            $table->decimal('height', 12, 4)->nullable();

            $table->foreignId('parent_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('color_id')->nullable()->constrained('colors')->nullOnDelete();

            $table->boolean('is_active')->default(true);
            $table->boolean('is_archived')->default(false);
            $table->boolean('is_brandable')->default(false);

            $table->jsonb('metadata')->nullable();

            $table->timestamp('last_price_updated_at')->nullable();
            $table->timestamp('expiration_date')->nullable();

            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();

            $table->string('material')->nullable();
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

        DB::statement('CREATE UNIQUE INDEX products_slug_unique ON products (slug) WHERE deleted_at IS NULL');

        Schema::create('product_supplier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->boolean('inquiries_enabled')->default(true);
            $table->string('supplier_sku')->nullable();
            $table->decimal('last_quoted_price', 14, 2)->nullable();
            $table->decimal('last_quoted_price_dollar', 14, 2)->nullable();
            $table->timestamp('last_quoted_at')->nullable();
            $table->unsignedInteger('max_capacity')->nullable();
            $table->unsignedInteger('used_capacity')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_supplier');
        Schema::dropIfExists('products');
    }
};
