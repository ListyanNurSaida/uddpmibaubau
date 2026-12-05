<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Observasi pascadonor dan reaksi. Setiap entri bersifat tambahan
     * (append-only); tindak lanjut dicatat sebagai entri baru.
     */
    public function up(): void
    {
        Schema::create('donation_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_id')->constrained()->cascadeOnDelete();
            $table->dateTime('observed_at');
            $table->boolean('has_reaction')->default(false)->index();
            $table->json('reactions')->nullable();
            $table->string('other_reaction', 255)->nullable();
            $table->string('onset', 20)->nullable();
            $table->string('severity', 20)->nullable()->index();
            $table->text('actions_taken')->nullable();
            $table->string('outcome', 20)->nullable();
            $table->string('follow_up', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('observed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_observations');
    }
};
