<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satu baris per pegawai per tanggal kerja. Waktu selalu dari server.
     */
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->foreignId('work_shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('present');
            $table->unsignedSmallInteger('late_minutes')->default(0);

            foreach (['check_in', 'check_out'] as $prefix) {
                $table->timestamp("{$prefix}_at")->nullable();
                $table->decimal("{$prefix}_latitude", 10, 7)->nullable();
                $table->decimal("{$prefix}_longitude", 10, 7)->nullable();
                $table->unsignedSmallInteger("{$prefix}_accuracy_m")->nullable();
                $table->unsignedInteger("{$prefix}_distance_m")->nullable();
                $table->foreignId("{$prefix}_location_id")->nullable()->constrained('work_locations')->nullOnDelete();
                $table->string("{$prefix}_mode", 20)->nullable();
                $table->string("{$prefix}_ip", 45)->nullable();
                $table->string("{$prefix}_user_agent", 512)->nullable();
            }

            $table->string('source', 20)->default('self');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index('work_date');
        });

        Schema::create('attendance_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('disk', 30);
            $table->string('path');
            $table->string('mime_type', 50);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['attendance_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_evidences');
        Schema::dropIfExists('attendances');
    }
};
