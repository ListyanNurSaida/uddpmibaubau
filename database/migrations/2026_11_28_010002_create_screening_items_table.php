<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar pertanyaan anamnesis dan pemeriksaan fisik. Diisi admin sesuai SOP;
     * sistem tidak menyediakan pertanyaan atau ambang klinis bawaan.
     */
    public function up(): void
    {
        Schema::create('screening_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('section', 20);
            $table->string('label', 255);
            $table->string('help_text', 255)->nullable();
            $table->string('answer_type', 20);
            $table->json('options')->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('attention_answer', 50)->nullable();
            $table->decimal('attention_below', 8, 2)->nullable();
            $table->decimal('attention_above', 8, 2)->nullable();
            $table->string('sop_reference', 150)->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screening_items');
    }
};
