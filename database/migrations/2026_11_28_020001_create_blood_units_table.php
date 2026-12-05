<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kantong primer hasil pengambilan darah (satu per donasi selesai).
     */
    public function up(): void
    {
        Schema::create('blood_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_id')->unique()->constrained()->restrictOnDelete();
            $table->string('bag_number', 30)->unique();
            $table->string('abo', 3)->nullable();
            $table->string('rh', 3)->nullable();
            $table->string('lab_status', 20)->default('pending')->index();
            $table->foreignId('lab_test_id')->nullable();
            $table->string('processing_status', 20)->default('pending')->index();
            $table->dateTime('collected_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blood_units');
    }
};
