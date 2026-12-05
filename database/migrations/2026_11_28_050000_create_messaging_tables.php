<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu konfigurasi gateway per kanal; kredensial terenkripsi.
        Schema::create('messaging_channels', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20)->unique();
            $table->string('driver', 40);
            $table->string('sender', 100)->nullable();
            $table->text('credentials')->nullable();
            $table->boolean('is_active')->default(false);
            $table->dateTime('last_test_at')->nullable();
            $table->string('last_test_status', 20)->nullable();
            $table->string('last_test_message', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->unsignedInteger('version')->default(1);
            $table->string('name', 150);
            $table->string('purpose', 40)->default('usage_notification');
            $table->string('channel', 20); // whatsapp | sms | both
            $table->text('body');
            $table->string('provider_template_name', 120)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->timestamps();

            $table->unique(['code', 'version']);
        });

        Schema::create('recipient_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_request_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relation', 60);
            $table->text('phone'); // terenkripsi
            $table->string('phone_masked', 30);
            $table->string('legal_basis', 40);
            $table->string('legal_basis_note', 500)->nullable();
            $table->string('verification_method', 40);
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at');
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoked_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('recipient_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_contact_id')->constrained()->restrictOnDelete();
            $table->foreignId('message_template_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('template_version');
            $table->string('channel', 20);
            $table->string('driver', 40);
            $table->text('body');
            $table->string('to_masked', 30);
            $table->json('allocation_ids');
            $table->string('usage_status', 20);
            $table->string('status', 20)->default('queued')->index();
            $table->string('provider_message_id', 191)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('manual_resends')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->dateTime('queued_at');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Log setiap percobaan (append-only).
        Schema::create('recipient_message_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_message_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20); // queued | sent | failed | retry | resend
            $table->string('driver', 40)->nullable();
            $table->string('provider_message_id', 191)->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipient_message_attempts');
        Schema::dropIfExists('recipient_messages');
        Schema::dropIfExists('recipient_contacts');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('messaging_channels');
    }
};
