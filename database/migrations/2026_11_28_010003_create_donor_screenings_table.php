<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Skrining per kunjungan. Bersifat final (tidak diubah/dihapus); koreksi
     * dilakukan dengan skrining baru.
     */
    public function up(): void
    {
        Schema::create('donor_screenings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_id')->constrained()->restrictOnDelete();
            $table->dateTime('screened_at')->index();
            $table->string('category', 20)->index();
            $table->foreignId('hospital_id')->nullable()->constrained()->nullOnDelete();
            $table->string('replacement_reference', 100)->nullable();
            $table->string('location_type', 20);
            $table->string('location_name', 150)->nullable();
            $table->json('answers')->nullable();
            $table->unsignedSmallInteger('attention_count')->default(0);
            $table->string('decision', 30)->index();
            $table->string('deferral_reason_code', 30)->nullable();
            $table->text('decision_reason')->nullable();
            $table->date('deferred_until')->nullable();
            $table->string('follow_up', 500)->nullable();
            $table->boolean('deferral_acknowledged')->default(false);
            $table->foreignId('screened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donor_screenings');
    }
};
