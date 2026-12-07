<?php

declare(strict_types=1);

use App\Http\Controllers\SupplierInvoice\SupplierInvoiceDeleteController;
use App\Http\Controllers\SupplierInvoice\SupplierInvoiceFileController;
use App\Http\Controllers\SupplierInvoice\SupplierInvoiceIndexController;
use App\Http\Controllers\SupplierInvoice\SupplierInvoiceRejectController;
use App\Http\Controllers\SupplierInvoice\SupplierInvoiceUpdateController;
use App\Http\Controllers\SupplierInvoice\SupplierInvoiceUploadController;
use App\Http\Controllers\SupplierInvoice\SupplierInvoiceValidateController;
use Illuminate\Support\Facades\Route;

Route::get('/supplier/purchase', [SupplierInvoiceIndexController::class, 'index'])->can('read transaction');
Route::post('/supplier/purchase/upload', [SupplierInvoiceUploadController::class, 'upload'])->can('create transaction');
Route::get('/supplier/purchase/file/{id}', [SupplierInvoiceFileController::class, 'show'])->can('read transaction');
Route::get('/supplier/purchase/update/{id}', [SupplierInvoiceUpdateController::class, 'update'])->can('create transaction');
Route::post('/supplier/purchase/validate', [SupplierInvoiceValidateController::class, 'save'])->can('create transaction');
Route::post('/supplier/purchase/reject/{id}', [SupplierInvoiceRejectController::class, 'reject'])->can('create transaction');
Route::delete('/supplier/purchase/delete/{id}', [SupplierInvoiceDeleteController::class, 'delete'])->can('create transaction');
