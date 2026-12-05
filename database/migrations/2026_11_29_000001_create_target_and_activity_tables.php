<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Modul Target & Pencapaian serta Kegiatan & Dokumentasi (Task 13, PRD 11 & 12).
     */
    public function up(): void
    {
        Schema::create('target_periods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('period_type', 20)->index();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedTinyInteger('week_starts_on')->default(1);
            $table->string('status', 20)->default('open')->index();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['period_type', 'starts_on', 'ends_on']);
        });

        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_period_id')->constrained('target_periods')->cascadeOnDelete();
            $table->string('metric_key', 60)->index();
            $table->string('title', 150);
            $table->string('unit', 30);
            $table->string('comparison_mode', 20)->default('at_least');
            $table->decimal('target_value', 12, 2);
            $table->string('scope_blood_group', 5)->nullable();
            $table->string('scope_rhesus', 5)->nullable();
            $table->string('scope_location', 150)->nullable();
            $table->foreignId('scope_work_unit_id')->nullable()->constrained('work_units')->nullOnDelete();
            $table->foreignId('scope_category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 30)->default('draft')->index();
            $table->decimal('manual_actual_value', 12, 2)->nullable();
            $table->text('definition_note')->nullable();
            $table->string('approval_note', 500)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('target_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->decimal('previous_value', 12, 2)->nullable();
            $table->decimal('new_value', 12, 2);
            $table->string('change_reason', 500);
            $table->string('approval_note', 500)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->foreignId('category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->foreignId('target_period_id')->nullable()->constrained('target_periods')->nullOnDelete();
            $table->foreignId('target_id')->nullable()->constrained('targets')->nullOnDelete();
            $table->foreignId('responsible_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('responsible_name', 150)->nullable();
            $table->string('activity_type', 30)->default('donor_drive')->index();
            $table->boolean('is_donor_schedule')->default(false)->index();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('location_name', 200);
            $table->string('address', 500)->nullable();
            $table->unsignedInteger('target_participants')->nullable();
            $table->unsignedInteger('actual_participants')->nullable();
            $table->unsignedInteger('target_bags')->nullable();
            $table->unsignedInteger('actual_bags')->nullable();
            $table->text('plan_summary')->nullable();
            $table->text('description')->nullable();
            $table->text('result_summary')->nullable();
            $table->text('evaluation_notes')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->boolean('show_on_landing')->default(true)->index();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'show_on_landing', 'starts_at']);
        });

        Schema::create('activity_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->string('caption', 255)->nullable();
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_cover')->default(false);
            $table->boolean('publication_approved')->default(false)->index();
            $table->string('consent_note', 500)->nullable();
            $table->foreignId('consent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('consent_at')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['activity_id', 'sort_order']);
        });

        Schema::create('activity_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->string('action', 40);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('note', 1000)->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('acted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_approvals');
        Schema::dropIfExists('activity_media');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('target_revisions');
        Schema::dropIfExists('targets');
        Schema::dropIfExists('target_periods');
    }
};
