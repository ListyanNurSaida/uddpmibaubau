<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permintaan darah. Data pasien diminimalkan: hanya nomor referensi RS,
     * inisial, dan indikasi (terenkripsi). Kolom terenkripsi bertipe text.
     */
    public function up(): void
    {
        Schema::create('blood_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 30)->unique();
            $table->string('source', 20)->index();
            $table->string('status', 30)->index();
            $table->foreignId('hospital_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hospital_name', 200)->nullable();
            $table->text('patient_reference')->nullable();
            $table->string('patient_initials', 10)->nullable();
            $table->char('patient_gender', 1)->nullable();
            $table->string('patient_abo', 3)->nullable();
            $table->string('patient_rh', 3)->nullable();
            $table->string('ward', 100)->nullable();
            $table->text('indication')->nullable();
            $table->string('urgency', 20)->index();
            $table->string('priority', 20)->nullable();
            $table->dateTime('needed_at')->nullable();
            $table->string('requester_name', 150);
            $table->string('requester_relation', 60)->nullable();
            $table->text('requester_phone')->nullable();
            $table->string('requester_phone_masked', 30)->nullable();
            $table->dateTime('consent_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('closing_reason', 500)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->index(['hospital_id', 'status']);
        });

        Schema::create('blood_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_type_id')->constrained('reference_items')->restrictOnDelete();
            $table->string('abo', 3)->nullable();
            $table->string('rh', 3)->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedSmallInteger('dispatched_quantity')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('blood_dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_number', 30)->unique();
            $table->foreignId('blood_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('dispatched_at');
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('received_by_name', 150);
            $table->string('transport_note', 500)->nullable();
            $table->string('evidence_path')->nullable();
            $table->timestamps();
        });

        Schema::create('blood_request_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('blood_request_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('blood_component_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->string('compatibility', 20);
            $table->string('compatibility_method', 100)->nullable();
            $table->string('compatibility_note', 255)->nullable();
            $table->string('group_override_reason', 500)->nullable();
            $table->string('fefo_override_reason', 500)->nullable();
            $table->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reserved_at');
            $table->foreignId('dispatch_id')->nullable()->constrained('blood_dispatches')->nullOnDelete();
            $table->string('hospital_status', 20)->nullable()->index();
            $table->dateTime('hospital_status_at')->nullable();
            $table->foreignId('hospital_status_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hospital_status_reason', 500)->nullable();
            $table->string('hospital_evidence_path')->nullable();
            $table->dateTime('return_received_at')->nullable();
            $table->string('cancelled_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['blood_component_id', 'status']);
        });

        Schema::create('blood_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('allocation_id')->nullable()->constrained('blood_request_allocations')->nullOnDelete();
            $table->string('event', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_label', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('blood_request_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blood_request_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name', 255);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blood_request_attachments');
        Schema::dropIfExists('blood_request_events');
        Schema::dropIfExists('blood_request_allocations');
        Schema::dropIfExists('blood_dispatches');
        Schema::dropIfExists('blood_request_items');
        Schema::dropIfExists('blood_requests');
    }
};
