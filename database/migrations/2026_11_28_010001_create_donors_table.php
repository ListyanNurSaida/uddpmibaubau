<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donors', function (Blueprint $table) {
            $table->id();
            $table->string('donor_number', 30)->unique();
            $table->string('identity_type', 20)->nullable();
            $table->string('identity_number', 40)->nullable();
            $table->string('name', 150);
            $table->string('name_normalized', 150)->index();
            $table->char('gender', 1);
            $table->string('birth_place', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('rhesus', 5)->nullable();
            $table->boolean('blood_group_confirmed')->default(false);
            $table->string('phone', 30)->nullable();
            $table->string('phone_normalized', 30)->nullable()->index();
            $table->string('email', 150)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->string('default_category', 20)->default('voluntary');
            $table->boolean('contact_consent')->default(false);
            $table->timestamp('contact_consent_at')->nullable();
            $table->string('eligibility_status', 30)->default('unknown')->index();
            $table->date('deferred_until')->nullable();
            $table->timestamp('last_screened_at')->nullable();
            $table->timestamp('last_donation_at')->nullable()->index();
            $table->unsignedInteger('donation_count')->default(0);
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('merged_into_id')->nullable()->constrained('donors')->nullOnDelete();
            $table->timestamp('merged_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['identity_type', 'identity_number']);
            $table->index(['blood_group', 'rhesus']);
            $table->index('birth_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donors');
    }
};
