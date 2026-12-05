<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 200);
            $table->string('kind', 20)->index(); // database | media
            $table->string('format', 20); // sql | sql.gz | zip
            $table->string('trigger_type', 20)->default('manual'); // manual | scheduled
            $table->string('retention_tier', 20)->default('daily'); // manual | daily | weekly | monthly
            $table->string('disk', 40)->default('local');
            $table->string('path', 255);
            $table->string('offsite_disk', 40)->nullable();
            $table->string('offsite_path', 255)->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->string('encryption_cipher', 40)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum_sha256', 64)->nullable();
            $table->boolean('includes_schema')->default(true);
            $table->boolean('includes_data')->default(true);
            $table->boolean('includes_indexes')->default(true);
            $table->boolean('includes_foreign_keys')->default(true);
            $table->boolean('includes_triggers')->default(true);
            $table->boolean('includes_routines')->default(true);
            $table->string('status', 20)->default('running')->index(); // running | completed | failed | pruned
            $table->text('error_message')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('restore_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_id')->constrained('backups')->cascadeOnDelete();
            $table->string('environment', 30); // isolated_test | production
            $table->string('target_label', 150);
            $table->string('status', 20); // completed | failed
            $table->unsignedInteger('duration_ms')->default(0);
            $table->boolean('checksum_verified')->default(false);
            $table->unsignedInteger('tables_restored')->default(0);
            $table->string('approval_reference', 150)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_logs');
        Schema::dropIfExists('backups');
    }
};
