<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('type', 20)->default('bank'); // cash | bank
            $table->string('bank_name', 100)->nullable();
            $table->string('account_number', 60)->nullable();
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('current_balance')->default(0);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('finance_tariffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_type_id')->constrained('reference_items')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('effective_from');
            $table->string('legal_basis', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['component_type_id', 'is_active']);
        });

        Schema::create('finance_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 35)->unique();
            $table->foreignId('finance_account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->string('type', 20)->index(); // income | expense | transfer
            $table->string('category', 40)->index(); // bppd | grant | operational | procurement | salary | other
            $table->date('transaction_date')->index();
            $table->unsignedBigInteger('amount');
            $table->string('description', 255);
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_number', 60)->nullable();
            $table->string('counterparty', 150)->nullable();
            $table->string('evidence_path')->nullable();
            $table->string('status', 25)->default('posted')->index(); // pending_approval | posted | rejected | reversed
            $table->foreignId('reversed_from_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reversed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 35)->unique();
            $table->foreignId('hospital_id')->constrained('hospitals')->restrictOnDelete();
            $table->foreignId('blood_dispatch_id')->nullable()->constrained('blood_dispatches')->nullOnDelete();
            $table->date('invoice_date')->index();
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('status', 25)->default('draft')->index(); // draft | issued | partially_paid | paid | void
            $table->string('notes', 500)->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('issued_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('finance_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finance_invoice_id')->constrained('finance_invoices')->cascadeOnDelete();
            $table->foreignId('component_type_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->string('description', 200);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('total_price');
            $table->timestamps();
        });

        Schema::create('finance_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_number', 35)->unique();
            $table->foreignId('finance_invoice_id')->constrained('finance_invoices')->cascadeOnDelete();
            $table->foreignId('finance_account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('finance_transaction_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
            $table->date('payment_date');
            $table->unsignedBigInteger('amount');
            $table->string('method', 30)->default('transfer'); // transfer | cash | giro
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_payments');
        Schema::dropIfExists('finance_invoice_items');
        Schema::dropIfExists('finance_invoices');
        Schema::dropIfExists('finance_transactions');
        Schema::dropIfExists('finance_tariffs');
        Schema::dropIfExists('finance_accounts');
    }
};
