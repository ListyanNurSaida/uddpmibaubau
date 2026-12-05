<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengambilan darah. Nomor donasi dan nomor kantong unik selamanya
     * (termasuk donasi yang dibatalkan) agar ketertelusuran terjaga.
     */
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->string('donation_number', 30)->unique();
            $table->string('bag_number', 30)->unique();
            $table->foreignId('donor_id')->constrained()->restrictOnDelete();
            $table->foreignId('screening_id')->unique()->constrained('donor_screenings')->restrictOnDelete();
            $table->string('category', 20)->index();
            $table->foreignId('bag_type_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->unsignedSmallInteger('volume_ml')->nullable();
            $table->dateTime('started_at')->index();
            $table->timestamp('ended_at')->nullable();
            $table->string('status', 20)->index();
            $table->string('incomplete_reason', 500)->nullable();
            $table->string('location_type', 20);
            $table->string('location_name', 150)->nullable();
            $table->foreignId('collector_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donations');
    }
};
