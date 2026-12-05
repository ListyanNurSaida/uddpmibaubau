<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logistik & inventaris (PRD 10): stok dihitung dari ledger transaksi,
 * bukan kolom jumlah yang diedit manual.
 *
 * Seluruh dokumen (permintaan pembelian, PO, penerimaan, permintaan &
 * pengeluaran, transfer, retur, barang rusak/hilang/kedaluwarsa, stock opname)
 * memakai satu tabel dokumen bertipe + baris dokumen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('location', 255)->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 200);
            $table->string('contact_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('tax_number', 40)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('logistic_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 200);
            $table->foreignId('category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->string('brand', 120)->nullable();
            $table->text('specification')->nullable();
            $table->decimal('min_stock', 14, 3)->default(0);
            $table->decimal('max_stock', 14, 3)->nullable();
            $table->boolean('track_batch')->default(false);
            $table->boolean('track_expiry')->default(false);
            $table->boolean('track_serial')->default(false);
            $table->boolean('is_asset')->default(false);
            $table->foreignId('default_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('storage_note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('logistic_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('number', 40)->unique();
            $table->string('status', 30);
            $table->date('document_date');
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('target_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('work_unit_id')->nullable()->constrained('work_units')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('logistic_documents')->nullOnDelete();
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference_number', 100)->nullable();
            $table->string('invoice_number', 100)->nullable();
            $table->string('purpose', 500)->nullable();
            $table->string('reason_type', 20)->nullable();
            $table->string('receipt_result', 20)->nullable();
            $table->boolean('emergency')->default(false);
            $table->date('needed_by')->nullable();
            $table->date('expected_at')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total_amount', 16, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approval_note', 500)->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_name', 150)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index(['type', 'document_date']);
        });

        Schema::create('logistic_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logistic_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('logistic_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_line_id')->nullable()->constrained('logistic_document_lines')->nullOnDelete();
            // Jumlah diminta/dipesan/diterima/dihitung (tergantung jenis dokumen).
            $table->decimal('quantity', 14, 3);
            $table->decimal('approved_quantity', 14, 3)->nullable();
            $table->decimal('accepted_quantity', 14, 3)->nullable();
            $table->decimal('rejected_quantity', 14, 3)->nullable();
            // Saldo sistem saat stock opname dimulai.
            $table->decimal('system_quantity', 14, 3)->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->decimal('unit_price', 16, 2)->nullable();
            $table->decimal('tax_percent', 5, 2)->nullable();
            $table->string('batch_no', 60)->default('');
            $table->date('expiry_date')->nullable();
            $table->string('serial_no', 80)->default('');
            $table->string('condition', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        // Saldo per barang × gudang × lot. Hanya diubah oleh InventoryLedger.
        Schema::create('logistic_stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logistic_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            // batch|kedaluwarsa|serial — kolom unik tunggal agar NULL tidak lolos dari indeks.
            $table->string('lot_key', 200);
            $table->string('batch_no', 60)->default('');
            $table->date('expiry_date')->nullable();
            $table->string('serial_no', 80)->default('');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->timestamps();

            $table->unique(['logistic_item_id', 'warehouse_id', 'lot_key']);
            $table->index(['warehouse_id', 'expiry_date']);
        });

        // Kartu stok: append-only.
        Schema::create('logistic_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logistic_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('logistic_document_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('logistic_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('logistic_stock_lot_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 16, 2)->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('logistic_movements')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['logistic_item_id', 'occurred_at']);
            $table->index(['warehouse_id', 'occurred_at']);
        });

        Schema::create('logistic_document_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('logistic_document_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 200);
            $table->foreignId('logistic_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('reference_items')->nullOnDelete();
            $table->string('brand', 120)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_no', 80)->nullable();
            $table->date('acquired_at')->nullable();
            $table->decimal('acquisition_cost', 16, 2)->nullable();
            $table->foreignId('source_document_id')->nullable()->constrained('logistic_documents')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('work_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('condition', 20)->default('good');
            $table->string('status', 20)->default('available')->index();
            $table->string('borrower', 150)->nullable();
            $table->date('loan_due_at')->nullable();
            $table->date('next_maintenance_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Riwayat aset (servis, kalibrasi, peminjaman, pindah, kondisi): append-only.
        Schema::create('asset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->date('event_date');
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('cost', 16, 2)->nullable();
            $table->string('borrower', 150)->nullable();
            $table->date('due_at')->nullable();
            $table->date('next_due_at')->nullable();
            $table->string('condition', 20)->nullable();
            $table->text('description')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // Bukti (surat jalan, faktur, foto, berita acara) — tidak pernah ditimpa.
        Schema::create('logistic_files', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('kind', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logistic_files');
        Schema::dropIfExists('asset_events');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('logistic_document_events');
        Schema::dropIfExists('logistic_movements');
        Schema::dropIfExists('logistic_stock_lots');
        Schema::dropIfExists('logistic_document_lines');
        Schema::dropIfExists('logistic_documents');
        Schema::dropIfExists('logistic_items');
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('warehouses');
    }
};
