<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parameter pemeriksaan laboratorium (mis. uji saring IMLTD) yang
     * dikonfigurasi sesuai SOP. Tidak ada parameter bawaan.
     */
    public function up(): void
    {
        Schema::create('lab_parameters', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('method', 150)->nullable();
            $table->string('result_type', 20);
            $table->json('options')->nullable();
            $table->json('pass_values')->nullable();
            $table->decimal('pass_min', 10, 3)->nullable();
            $table->decimal('pass_max', 10, 3)->nullable();
            $table->string('unit', 20)->nullable();
            $table->boolean('required_for_release')->default(true);
            $table->string('sop_reference', 150)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_parameters');
    }
};
