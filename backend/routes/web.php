<?php

use App\Http\Controllers\AccountingInterpretationController;
use App\Http\Controllers\AccountMovementController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentExportController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PostingController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');

Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
Route::get('/invoices/export/csv', [DocumentExportController::class, 'exportInvoicesCsv'])->name('invoices.export.csv');
Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
Route::get('/invoices/{invoice}/print', [DocumentExportController::class, 'printInvoice'])->name('invoices.print');
Route::get('/invoices/{invoice}/pdf', [DocumentExportController::class, 'downloadInvoicePdf'])->name('invoices.pdf');
Route::get('/invoices/{invoice}/csv', [DocumentExportController::class, 'exportInvoiceCsv'])->name('invoices.csv');
Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');

Route::get('/credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
Route::get('/credit-notes/export/csv', [DocumentExportController::class, 'exportCreditNotesCsv'])->name('credit-notes.export.csv');
Route::get('/invoices/{invoice}/credit-notes/create', [CreditNoteController::class, 'create'])->name('credit-notes.create');
Route::post('/invoices/{invoice}/credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store');
Route::get('/credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show');
Route::get('/credit-notes/{creditNote}/print', [DocumentExportController::class, 'printCreditNote'])->name('credit-notes.print');
Route::get('/credit-notes/{creditNote}/pdf', [DocumentExportController::class, 'downloadCreditNotePdf'])->name('credit-notes.pdf');
Route::post('/credit-notes/{creditNote}/issue', [CreditNoteController::class, 'issue'])->name('credit-notes.issue');

Route::get('/postings', [PostingController::class, 'index'])->name('postings.index');
Route::get('/postings/export/csv', [DocumentExportController::class, 'exportPostingsCsv'])->name('postings.export.csv');

Route::get('/accounts', [AccountMovementController::class, 'index'])->name('accounts.index');
Route::get('/accounts/{accountCode}', [AccountMovementController::class, 'show'])->name('accounts.show');

Route::get('/accounting-interpretation', AccountingInterpretationController::class)->name('accounting-interpretation.index');

Route::get('/audit-logs', AuditLogController::class)->name('audit-logs.index');
