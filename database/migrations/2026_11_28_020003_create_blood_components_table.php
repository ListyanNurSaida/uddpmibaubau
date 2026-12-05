<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Produk darah yang disimpan (satu baris = satu kantong produk).
     * Status hanya diubah melalui transaksi pada blood_movements.
     */
    public function up(): void
    {
        Schema::create('blood_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_number', 40)->unique();
            $table->foreignId('blood_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('component_type_id')->constrained('reference_items')->restrictOnDelete();
            $table->string('abo', 3)->nullable();
            $table->string('rh', 3)->nullable();
            $table->unsignedSmallInteger('volume_ml')->nullable();
            $table->dateTime('produced_at');
            $table->dateTime('expires_at')->index();
            $table->foreignId('storage_location_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->string('status_reason', 500)->nullable();
            $table->foreignId('hospital_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->foreignId('produced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'component_type_id', 'abo', 'rh']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blood_components');
    }
};
