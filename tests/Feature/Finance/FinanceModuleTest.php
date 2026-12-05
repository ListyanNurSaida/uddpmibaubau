<?php

use App\Actions\Distribution\AllocateComponent;
use App\Actions\Distribution\DispatchAllocations;
use App\Actions\Distribution\TransitionBloodRequest;
use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\FinanceAccount;
use App\Models\FinanceInvoice;
use App\Models\FinanceTariff;
use App\Models\FinanceTransaction;
use App\Models\Hospital;
use App\Models\LabParameter;
use App\Models\ReferenceItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->artisan('access:sync-permissions');
    Storage::fake('local');
});

test('keuangan role can access finance pages and guests or unauthorized users are blocked', function () {
    $this->get(route('finance.dashboard'))->assertRedirect(route('login'));

    $plain = User::factory()->create();
    $this->actingAs($plain)->get(route('finance.dashboard'))->assertForbidden();

    $financeUser = User::factory()->create();
    $financeRole = Role::query()->where('slug', 'keuangan')->firstOrFail();
    $financeUser->roles()->sync([$financeRole->id]);

    $this->actingAs($financeUser->fresh())
        ->get(route('finance.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('finance/dashboard'));

    $this->actingAs($financeUser->fresh())
        ->get(route('finance.accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('finance/accounts'));

    $this->actingAs($financeUser->fresh())
        ->get(route('finance.tariffs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('finance/tariffs'));

    $this->actingAs($financeUser->fresh())
        ->get(route('finance.transactions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('finance/transactions')->has('table.options')->has('query'));

    $this->actingAs($financeUser->fresh())
        ->get(route('finance.invoices.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('finance/invoices')->has('table.options')->has('query'));
});

test('accounts and bppd tariffs can be managed and storing newer tariff deactivates prior active tariff', function () {
    $admin = User::factory()->withPermissions(
        'finance-accounts.view',
        'finance-accounts.create',
        'finance-accounts.update',
        'finance-tariffs.view',
        'finance-tariffs.create',
    )->create();

    $this->actingAs($admin)->post(route('finance.accounts.store'), [
        'code' => 'kas-01',
        'name' => 'Kas Operasional UDD',
        'type' => 'cash',
        'opening_balance' => 5000000,
        'notes' => 'Saldo awal kas bendahara',
    ])->assertSessionHasNoErrors();

    $account = FinanceAccount::query()->where('code', 'KAS-01')->firstOrFail();
    expect($account->current_balance)->toBe(5000000);

    $this->actingAs($admin)->put(route('finance.accounts.update', $account), [
        'name' => 'Kas Utama UDD',
        'type' => 'cash',
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect($account->fresh()->name)->toBe('Kas Utama UDD');
    expect(AuditLog::query()->where('event', 'finance.account_created')->exists())->toBeTrue();
    expect(AuditLog::query()->where('event', 'finance.account_updated')->exists())->toBeTrue();

    $prc = ReferenceItem::query()->firstOrCreate(
        ['type' => 'blood-components', 'code' => 'PRC'],
        ['name' => 'Packed Red Cells'],
    );

    $this->actingAs($admin)->post(route('finance.tariffs.store'), [
        'component_type_id' => $prc->id,
        'amount' => 360000,
        'effective_from' => '2026-01-01',
        'legal_basis' => 'SK Pengurus PMI',
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('finance.tariffs.store'), [
        'component_type_id' => $prc->id,
        'amount' => 490000,
        'effective_from' => '2026-06-01',
        'legal_basis' => 'Penyesuaian BPPD 2026',
    ])->assertSessionHasNoErrors();

    expect(FinanceTariff::query()->where('component_type_id', $prc->id)->where('is_active', true)->count())->toBe(1);
    expect(FinanceTariff::query()->where('component_type_id', $prc->id)->where('is_active', true)->value('amount'))->toBe(490000);
});

test('cash ledger enforces four-eyes expense approval, non-destructive reversal, safe evidence, and exports', function () {
    $maker = User::factory()->withPermissions(
        'finance-transactions.view',
        'finance-transactions.create',
        'finance-transactions.approve',
        'finance-transactions.export',
    )->create();
    $checker = User::factory()->withPermissions(
        'finance-transactions.view',
        'finance-transactions.approve',
        'finance-transactions.reject',
        'finance-transactions.reverse',
    )->create();

    $account = FinanceAccount::query()->create([
        'code' => 'BANK-01',
        'name' => 'Rekening Giro BPPD',
        'type' => 'bank',
        'bank_name' => 'Bank Sultra',
        'opening_balance' => 5000000,
        'current_balance' => 5000000,
        'is_active' => true,
    ]);

    // 1. Pemasukan langsung terposting
    $this->actingAs($maker)->post(route('finance.transactions.store'), [
        'finance_account_id' => $account->id,
        'type' => 'income',
        'category' => 'grant',
        'transaction_date' => '2026-11-30',
        'amount' => 1000000,
        'description' => 'Hibah operasional PMI',
        'counterparty' => 'Pemkot Baubau',
    ])->assertSessionHasNoErrors();

    $income = FinanceTransaction::query()->where('type', 'income')->firstOrFail();
    expect($income->status)->toBe('posted');
    expect($account->fresh()->current_balance)->toBe(6000000);

    // 2. Upload berbahaya ditolak UploadedFileScanner
    $badEvidence = UploadedFile::fake()->createWithContent('malicious.pdf', "<?php system('id'); ?>");
    $this->actingAs($maker)->post(route('finance.transactions.store'), [
        'finance_account_id' => $account->id,
        'type' => 'expense',
        'category' => 'operational',
        'transaction_date' => '2026-11-30',
        'amount' => 500000,
        'description' => 'Uji unggah file berbahaya',
        'evidence' => $badEvidence,
    ])->assertSessionHasErrors('file');

    // 3. Pengeluaran valid menunggu persetujuan + bukti tersimpan privat
    $safeEvidence = UploadedFile::fake()->createWithContent('kwitansi.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF");
    $this->actingAs($maker)->post(route('finance.transactions.store'), [
        'finance_account_id' => $account->id,
        'type' => 'expense',
        'category' => 'procurement',
        'transaction_date' => '2026-11-30',
        'amount' => 1500000,
        'description' => 'Pembelian reagen crossmatch',
        'counterparty' => 'PT Medika Nusantara',
        'evidence' => $safeEvidence,
    ])->assertSessionHasNoErrors();

    $expense = FinanceTransaction::query()->where('type', 'expense')->firstOrFail();
    expect($expense->status)->toBe('pending_approval');
    expect($expense->evidence_path)->not->toBeNull();
    expect($account->fresh()->current_balance)->toBe(6000000);

    // Pembuat non-superadmin tidak boleh menyetujui transaksinya sendiri
    $this->actingAs($maker)
        ->post(route('finance.transactions.approve', $expense))
        ->assertSessionHasErrors('transaction');

    // Checker menyetujui pengeluaran -> saldo berkurang
    $this->actingAs($checker)
        ->post(route('finance.transactions.approve', $expense))
        ->assertSessionHasNoErrors();

    expect($expense->fresh()->status)->toBe('posted');
    expect($account->fresh()->current_balance)->toBe(4500000);

    // Bukti dapat diakses oleh pengguna berwenang dengan header no-store
    $evidenceRes = $this->actingAs($checker)->get(route('finance.transactions.evidence', $expense));
    $evidenceRes->assertOk();
    expect((string) $evidenceRes->headers->get('Cache-Control'))->toContain('no-store');

    // 4. Pengeluaran melebihi saldo ditolak saat approve
    $this->actingAs($maker)->post(route('finance.transactions.store'), [
        'finance_account_id' => $account->id,
        'type' => 'expense',
        'category' => 'operational',
        'transaction_date' => '2026-11-30',
        'amount' => 9000000,
        'description' => 'Pengadaan alat melebihi saldo',
    ])->assertSessionHasNoErrors();

    $tooBig = FinanceTransaction::query()->where('amount', 9000000)->firstOrFail();
    $this->actingAs($checker)
        ->post(route('finance.transactions.approve', $tooBig))
        ->assertSessionHasErrors('amount');

    // Tolak pengeluaran tersebut
    $this->actingAs($checker)
        ->post(route('finance.transactions.reject', $tooBig), ['reason' => 'Saldo rekening belum mencukupi'])
        ->assertSessionHasNoErrors();
    expect($tooBig->fresh()->status)->toBe('rejected');

    // 5. Reversal pemasukan terposting membuat jurnal balik tanpa menghapus histori
    $this->actingAs($checker)
        ->post(route('finance.transactions.reverse', $income), ['reason' => 'Koreksi salah akun kas'])
        ->assertSessionHasNoErrors();

    expect($income->fresh()->status)->toBe('reversed');
    expect($account->fresh()->current_balance)->toBe(3500000);
    expect(FinanceTransaction::query()->where('reversed_from_id', $income->id)->exists())->toBeTrue();

    // 6. Ekspor mutasi CSV, XLSX, PDF
    foreach (['csv', 'xlsx', 'pdf'] as $fmt) {
        $this->actingAs($maker)
            ->get(route('finance.transactions.export', ['format' => $fmt]))
            ->assertOk();
    }

    expect(AuditLog::query()->where('event', 'finance.transactions_exported')->count())->toBe(3);
});

test('bppd invoices link to blood dispatch tariffs, post income on payment, and block double billing or invalid voids', function () {
    LabParameter::factory()->create();
    $prc = ReferenceItem::query()->firstOrCreate(
        ['type' => 'blood-components', 'code' => 'PRC'],
        ['name' => 'Packed Red Cells'],
    );

    FinanceTariff::query()->create([
        'component_type_id' => $prc->id,
        'amount' => 490000,
        'effective_from' => '2026-01-01',
        'legal_basis' => 'SK Tarif UDD',
        'is_active' => true,
    ]);

    $account = FinanceAccount::query()->create([
        'code' => 'BANK-BPPD',
        'name' => 'Rekening Penerimaan BPPD',
        'type' => 'bank',
        'opening_balance' => 0,
        'current_balance' => 0,
        'is_active' => true,
    ]);

    $hospital = Hospital::factory()->create(['name' => 'RSUD Kota Baubau']);
    $approver = User::factory()->withPermissions('blood-requests.approve')->create();
    $dispatcher = User::factory()->withPermissions('blood-dispatch.create')->create();

    $bloodRequest = BloodRequest::factory()->status('verified')->create(['hospital_id' => $hospital->id]);
    $reqItem = $bloodRequest->items()->create([
        'component_type_id' => $prc->id,
        'abo' => 'O',
        'rh' => 'POS',
        'quantity' => 1,
    ]);
    app(TransitionBloodRequest::class)->approve($bloodRequest, $approver, 'Siap dilayani');
    $bag = BloodComponent::factory()->released()->create([
        'component_type_id' => $prc->id,
        'abo' => 'O',
        'rh' => 'POS',
        'expires_at' => now()->addDays(14),
    ]);
    $allocation = app(AllocateComponent::class)->handle(
        $reqItem,
        $bag,
        ['compatibility' => 'compatible', 'compatibility_method' => 'Gel test'],
        $dispatcher,
    );
    $dispatch = app(DispatchAllocations::class)->handle(
        $bloodRequest->fresh(),
        [$allocation->id],
        'Kurir RSUD',
        'Coolbox 2-6C',
        $dispatcher,
    );

    $financeUser = User::factory()->withPermissions(
        'finance.view',
        'finance-invoices.view',
        'finance-invoices.create',
        'finance-invoices.issue',
        'finance-invoices.pay',
        'finance-invoices.void',
        'finance-invoices.export',
    )->create();

    // Buat tagihan otomatis dari dokumen serah terima darah
    $this->actingAs($financeUser)->post(route('finance.invoices.store'), [
        'hospital_id' => $hospital->id,
        'blood_dispatch_id' => $dispatch->id,
        'invoice_date' => '2026-11-30',
        'due_date' => '2026-12-30',
    ])->assertSessionHasNoErrors();

    $invoice = FinanceInvoice::query()->where('blood_dispatch_id', $dispatch->id)->firstOrFail();
    expect($invoice->subtotal)->toBe(490000);
    expect($invoice->status)->toBe('draft');

    // Cegah penagihan ganda atas pengiriman darah yang sama
    $this->actingAs($financeUser)->post(route('finance.invoices.store'), [
        'hospital_id' => $hospital->id,
        'blood_dispatch_id' => $dispatch->id,
        'invoice_date' => '2026-11-30',
    ])->assertSessionHasErrors('blood_dispatch_id');

    // Terbitkan tagihan
    $this->actingAs($financeUser)
        ->post(route('finance.invoices.issue', $invoice))
        ->assertSessionHasNoErrors();
    expect($invoice->fresh()->status)->toBe('issued');

    // Tolak pembayaran melebihi sisa tagihan
    $this->actingAs($financeUser)->post(route('finance.invoices.pay', $invoice), [
        'finance_account_id' => $account->id,
        'payment_date' => '2026-11-30',
        'amount' => 600000,
        'method' => 'transfer',
    ])->assertSessionHasErrors('amount');

    // Pembayaran sebagian (Rp 200.000) -> status partially_paid + kas masuk otomatis Rp 200.000
    $this->actingAs($financeUser)->post(route('finance.invoices.pay', $invoice), [
        'finance_account_id' => $account->id,
        'payment_date' => '2026-11-30',
        'amount' => 200000,
        'method' => 'transfer',
        'reference' => 'TRF-001',
    ])->assertSessionHasNoErrors();

    expect($invoice->fresh()->status)->toBe('partially_paid');
    expect($account->fresh()->current_balance)->toBe(200000);

    // Tagihan yang sudah menerima pembayaran tidak bisa dibatalkan
    $this->actingAs($financeUser)->post(route('finance.invoices.void', $invoice), [
        'reason' => 'Coba batal setelah bayar',
    ])->assertSessionHasErrors('status');

    // Pelunasan sisa Rp 290.000 -> status paid + kas total Rp 490.000
    $this->actingAs($financeUser)->post(route('finance.invoices.pay', $invoice), [
        'finance_account_id' => $account->id,
        'payment_date' => '2026-11-30',
        'amount' => 290000,
        'method' => 'transfer',
        'reference' => 'TRF-002',
    ])->assertSessionHasNoErrors();

    $invoice->refresh();
    expect($invoice->status)->toBe('paid');
    expect($invoice->remainingAmount())->toBe(0);
    expect($account->fresh()->current_balance)->toBe(490000);
    expect(FinanceTransaction::query()->where('category', 'bppd')->where('status', 'posted')->count())->toBe(2);

    // Tagihan manual draft tanpa pembayaran dapat dibatalkan (void)
    $this->actingAs($financeUser)->post(route('finance.invoices.store'), [
        'hospital_id' => $hospital->id,
        'invoice_date' => '2026-11-30',
        'items' => [
            ['component_type_id' => $prc->id, 'description' => 'Tagihan manual uji', 'quantity' => 1, 'unit_price' => 150000],
        ],
    ])->assertSessionHasNoErrors();

    $manualInvoice = FinanceInvoice::query()->whereNull('blood_dispatch_id')->firstOrFail();
    $this->actingAs($financeUser)->post(route('finance.invoices.void', $manualInvoice), [
        'reason' => 'Salah input rumah sakit',
    ])->assertSessionHasNoErrors();
    expect($manualInvoice->fresh()->status)->toBe('void');

    foreach (['csv', 'xlsx', 'pdf'] as $fmt) {
        $this->actingAs($financeUser)
            ->get(route('finance.invoices.export', ['format' => $fmt]))
            ->assertOk();
    }
});
