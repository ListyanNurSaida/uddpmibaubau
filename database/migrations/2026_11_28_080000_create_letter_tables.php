<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incoming_letters', function (Blueprint $table) {
            $table->id();
            // Nomor agenda internal; nomor asli pengirim disimpan terpisah.
            $table->string('agenda_number', 60)->unique();
            $table->dateTime('received_at');
            $table->string('original_number', 120)->nullable();
            $table->date('original_date')->nullable();
            $table->string('sender', 200);
            $table->string('subject', 300);
            $table->foreignId('category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->string('urgency', 20)->default('normal');
            $table->string('confidentiality', 20)->default('normal');
            $table->string('channel', 20)->default('physical');
            $table->text('summary')->nullable();
            $table->string('status', 30)->default('registered')->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closing_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('letter_dispositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incoming_letter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('letter_dispositions')->nullOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('instruction');
            $table->string('priority', 20)->default('normal');
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->text('response')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->dateTime('last_reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('outgoing_letters', function (Blueprint $table) {
            $table->id();
            // Nomor final hanya diisi saat terbit; unik dan tidak pernah dipakai ulang.
            $table->string('number', 120)->nullable()->unique();
            $table->foreignId('category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->string('subject', 300);
            $table->string('recipient', 300);
            $table->text('recipient_address')->nullable();
            $table->text('basis')->nullable();
            $table->longText('body');
            $table->string('attachment_note', 120)->nullable();
            $table->text('carbon_copy')->nullable();
            $table->string('confidentiality', 20)->default('normal');
            $table->foreignId('signatory_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('parent_id')->nullable()->constrained('outgoing_letters')->nullOnDelete();
            $table->date('letter_date')->nullable();
            $table->json('final_snapshot')->nullable();
            $table->string('content_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->string('sent_method', 30)->nullable();
            $table->string('sent_note', 500)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
        });

        // Versi isi surat keluar (setiap simpan draf & saat terbit), append-only.
        Schema::create('outgoing_letter_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outgoing_letter_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['outgoing_letter_id', 'version']);
        });

        Schema::create('outgoing_letter_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outgoing_letter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 20); // approved | returned
            $table->text('note')->nullable();
            $table->unsignedInteger('version');
            $table->timestamp('created_at')->useCurrent();
        });

        // Lampiran/pindaian (surat masuk & keluar); tidak pernah ditimpa.
        Schema::create('letter_files', function (Blueprint $table) {
            $table->id();
            $table->morphs('letter');
            $table->string('kind', 20); // scan | attachment | signed | sent_evidence
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('letter_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('letter');
            $table->string('event', 40);
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('letter_events');
        Schema::dropIfExists('letter_files');
        Schema::dropIfExists('outgoing_letter_reviews');
        Schema::dropIfExists('outgoing_letter_versions');
        Schema::dropIfExists('outgoing_letters');
        Schema::dropIfExists('letter_dispositions');
        Schema::dropIfExists('incoming_letters');
    }
};
