<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name');
            $table->string('organization_work_area')->nullable();
            $table->string('national_id')->nullable();
            $table->string('sepidar_code')->nullable()->unique();
            $table->string('trade_name')->nullable();
            $table->string('industry')->nullable();
            $table->string('economic_code')->nullable();
            $table->unsignedInteger('number_of_employees')->default(0);
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('address_name')->nullable();
            $table->foreignId('state_id')->nullable()->constrained('states')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->text('address_detail')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('phone_number')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('customer_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('organizational_unit')->nullable();
            $table->string('organizational_position')->nullable();
            $table->boolean('is_default')->default(false);
            $table->text('relationship_description')->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_user');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
    }
};
