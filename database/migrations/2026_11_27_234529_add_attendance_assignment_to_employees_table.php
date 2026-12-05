<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lokasi kerja dan shift bawaan pegawai (opsional).
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('work_location_id')->nullable()->after('supervisor_id')->constrained()->nullOnDelete();
            $table->foreignId('work_shift_id')->nullable()->after('work_location_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_shift_id');
            $table->dropConstrainedForeignId('work_location_id');
        });
    }
};
