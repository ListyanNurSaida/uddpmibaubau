<?php

namespace App\Http\Controllers\Finance;

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Keuangan UDD PMI (kas/bank, tarif BPPD, mutasi, tagihan RS)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('finance')->name('finance.')->group(function () {
    Route::get('/', FinanceDashboardController::class)->name('dashboard');

    Route::get('accounts', [FinanceAccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [FinanceAccountController::class, 'store'])->name('accounts.store');
    Route::put('accounts/{account}', [FinanceAccountController::class, 'update'])->name('accounts.update');

    Route::get('tariffs', [FinanceTariffController::class, 'index'])->name('tariffs.index');
    Route::post('tariffs', [FinanceTariffController::class, 'store'])->name('tariffs.store');
    Route::put('tariffs/{tariff}', [FinanceTariffController::class, 'update'])->name('tariffs.update');

    Route::get('transactions', [FinanceTransactionController::class, 'index'])->name('transactions.index');
    Route::post('transactions', [FinanceTransactionController::class, 'store'])->name('transactions.store');
    Route::get('transactions/export', [FinanceTransactionController::class, 'export'])->name('transactions.export');
    Route::post('transactions/{transaction}/approve', [FinanceTransactionController::class, 'approve'])->name('transactions.approve');
    Route::post('transactions/{transaction}/reject', [FinanceTransactionController::class, 'reject'])->name('transactions.reject');
    Route::post('transactions/{transaction}/reverse', [FinanceTransactionController::class, 'reverse'])->name('transactions.reverse');
    Route::get('transactions/{transaction}/evidence', [FinanceTransactionController::class, 'evidence'])->name('transactions.evidence');

    Route::get('invoices', [FinanceInvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices', [FinanceInvoiceController::class, 'store'])->name('invoices.store');
    Route::get('invoices/export', [FinanceInvoiceController::class, 'export'])->name('invoices.export');
    Route::get('invoices/{invoice}', [FinanceInvoiceController::class, 'show'])->name('invoices.show');
    Route::post('invoices/{invoice}/issue', [FinanceInvoiceController::class, 'issue'])->name('invoices.issue');
    Route::post('invoices/{invoice}/pay', [FinanceInvoiceController::class, 'pay'])->name('invoices.pay');
    Route::post('invoices/{invoice}/void', [FinanceInvoiceController::class, 'void'])->name('invoices.void');
});
