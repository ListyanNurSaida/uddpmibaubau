<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hasil laboratorium per kantong. Diinput satu petugas dan divalidasi
     * petugas lain. Hasil final tidak diubah; pemeriksaan ulang = data baru.
     */
    public function up(): void
    {
        Schema::create('lab_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_unit_id')->constrained()->restrictOnDelete();
            $table->dateTime('tested_at');
            $table->string('abo', 3)->nullable();
            $table->string('rh', 3)->nullable();
            $table->string('status', 20)->index();
            $table->string('outcome', 20)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->string('validation_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('lab_test_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lab_parameter_id')->nullable()->constrained()->nullOnDelete();
            $table->json('parameter');
            $table->string('result', 100)->nullable();
            $table->boolean('is_pass')->nullable();
            $table->boolean('required_for_release')->default(false);
            $table->string('reagent_lot', 60)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_test_details');
        Schema::dropIfExists('lab_tests');
    }
};
