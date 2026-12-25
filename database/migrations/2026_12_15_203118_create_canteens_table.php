<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canteens', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->string('canteen_name');
            $table->string('canteen_code', 50)->unique();

            // Odoo integration
            $table->unsignedInteger('odoo_warehouse_id')->nullable();
            $table->unsignedInteger('odoo_pos_config_id')->nullable();

            // Canteen operator information
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email')->nullable();

            // Operating hours
            $table->time('opening_time')->nullable();
            $table->time('closing_time')->nullable();

            // Pre-order settings
            $table->time('preorder_cutoff_time')->nullable();
            $table->boolean('preorder_enabled')->default(false);

            // Status
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canteens');
    }
};