<?php

use App\Http\Controllers\Api\CreditNoteApiController;
use App\Http\Controllers\Api\InvoiceApiController;
use App\Http\Controllers\Api\LedgerApiController;
use App\Http\Controllers\DocumentExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/dashboard', [LedgerApiController::class, 'dashboard']);

    Route::get('/customers', [LedgerApiController::class, 'customers']);
    Route::post('/customers', [LedgerApiController::class, 'storeCustomer']);

    Route::get('/invoices', [InvoiceApiController::class, 'index']);
    Route::get('/invoices/export/csv', [DocumentExportController::class, 'exportInvoicesCsv']);
    Route::post('/invoices', [InvoiceApiController::class, 'store']);
    Route::get('/invoices/{invoice}', [InvoiceApiController::class, 'show']);
    Route::get('/invoices/{invoice}/pdf', [DocumentExportController::class, 'downloadInvoicePdf']);
    Route::get('/invoices/{invoice}/csv', [DocumentExportController::class, 'exportInvoiceCsv']);
    Route::post('/invoices/{invoice}/issue', [InvoiceApiController::class, 'issue']);
    Route::get('/invoices/{invoice}/accounting-interpretation', [InvoiceApiController::class, 'accountingInterpretation']);

    Route::post('/invoices/{invoice}/credit-notes', [CreditNoteApiController::class, 'store']);
    Route::get('/credit-notes/export/csv', [DocumentExportController::class, 'exportCreditNotesCsv']);
    Route::get('/credit-notes/{creditNote}', [CreditNoteApiController::class, 'show']);
    Route::get('/credit-notes/{creditNote}/pdf', [DocumentExportController::class, 'downloadCreditNotePdf']);
    Route::post('/credit-notes/{creditNote}/issue', [CreditNoteApiController::class, 'issue']);
    Route::get('/credit-notes/{creditNote}/accounting-interpretation', [CreditNoteApiController::class, 'accountingInterpretation']);

    Route::get('/postings', [LedgerApiController::class, 'postings']);
    Route::get('/postings/export/csv', [DocumentExportController::class, 'exportPostingsCsv']);
    Route::get('/accounts/{accountCode}/movements', [LedgerApiController::class, 'accountMovements']);
    Route::get('/audit-logs', [LedgerApiController::class, 'auditLogs']);
});
