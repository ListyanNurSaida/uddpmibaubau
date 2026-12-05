<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ledger pergerakan stok (append-only). quantity = perubahan stok fisik
     * di UDD (+1 masuk, -1 keluar, 0 perubahan status/lokasi).
     */
    public function up(): void
    {
        Schema::create('blood_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_component_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index();
            $table->smallInteger('quantity');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('from_location_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->foreignId('component_type_id')->constrained('reference_items')->restrictOnDelete();
            $table->string('abo', 3)->nullable();
            $table->string('rh', 3)->nullable();
            $table->foreignId('hospital_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('evidence_path')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('occurred_at')->index();
            $table->timestamps();

            $table->index(['component_type_id', 'abo', 'rh', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blood_movements');
    }
};
