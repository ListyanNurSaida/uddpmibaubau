<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('title', 200);
            $table->json('blood_groups');
            $table->json('component_type_ids')->nullable();
            $table->unsignedInteger('target_bags')->nullable();
            $table->text('message');
            $table->text('voluntary_call');
            $table->string('location', 255);
            $table->boolean('include_schedules')->default(true);
            $table->json('schedule_ids')->nullable();
            $table->string('official_contact_label', 150)->nullable();
            $table->string('official_contact_phone', 40)->nullable();
            $table->string('official_contact_whatsapp', 40)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 30)->default('draft')->index();
            $table->boolean('auto_deactivate_when_fulfilled')->default(false);
            $table->dateTime('needs_review_at')->nullable();
            $table->dateTime('fulfilled_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('archive_reason')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('stock_announcement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_announcement_id')->constrained('stock_announcements')->cascadeOnDelete();
            $table->string('action', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_announcement_events');
        Schema::dropIfExists('stock_announcements');
    }
};
