<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_component_id')->constrained()->restrictOnDelete();
            $table->string('direction', 10);
            $table->string('reason', 1000);
            $table->string('evidence_path');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('movement_id')->nullable()->constrained('blood_movements')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_thresholds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_type_id')->nullable()->constrained('reference_items')->cascadeOnDelete();
            $table->string('abo', 3);
            $table->unsignedInteger('critical_below');
            $table->unsignedInteger('low_below');
            $table->timestamps();

            $table->unique(['component_type_id', 'abo']);
        });

        Schema::create('storage_temperature_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storage_location_id')->constrained('reference_items')->cascadeOnDelete();
            $table->dateTime('recorded_at')->index();
            $table->decimal('temperature', 5, 1);
            $table->boolean('out_of_range')->default(false)->index();
            $table->string('action_taken', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_temperature_logs');
        Schema::dropIfExists('stock_thresholds');
        Schema::dropIfExists('stock_adjustments');
    }
};
