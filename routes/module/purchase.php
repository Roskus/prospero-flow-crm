<?php

declare(strict_types=1);

use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceAttachmentController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceCancelController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceConfirmController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceCreateController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceDeleteController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceEditController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceSaveController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceShowController;
use App\Http\Controllers\Purchase\Invoice\PurchaseInvoiceUpdateController;
use App\Http\Controllers\Purchase\Payment\PurchasePaymentCreateController;
use App\Http\Controllers\Purchase\Payment\PurchasePaymentDeleteController;
use App\Http\Controllers\Purchase\Payment\PurchasePaymentSaveController;
use App\Http\Controllers\Purchase\PurchaseCancelController;
use App\Http\Controllers\Purchase\PurchaseCreateController;
use App\Http\Controllers\Purchase\PurchaseDeleteController;
use App\Http\Controllers\Purchase\PurchaseEditController;
use App\Http\Controllers\Purchase\PurchaseIndexController;
use App\Http\Controllers\Purchase\PurchaseProductSearchController;
use App\Http\Controllers\Purchase\PurchaseSaveController;
use App\Http\Controllers\Purchase\PurchaseShowController;
use App\Http\Controllers\Purchase\PurchaseUpdateController;
use Illuminate\Support\Facades\Route;

Route::get('/purchase', [PurchaseIndexController::class, 'index'])
    ->name('purchase.index')
    ->can('read purchase');
Route::get('/purchase/create', [PurchaseCreateController::class, 'create'])
    ->name('purchase.create')
    ->can('create purchase');
Route::post('/purchase/save', [PurchaseSaveController::class, 'save'])
    ->name('purchase.save')
    ->can('create purchase');
Route::get('/purchase/show/{id}', [PurchaseShowController::class, 'show'])
    ->name('purchase.show')
    ->can('read purchase');
Route::get('/purchase/update/{id}', [PurchaseEditController::class, 'edit'])
    ->name('purchase.edit')
    ->can('update purchase');
Route::post('/purchase/update/{id}', [PurchaseUpdateController::class, 'update'])
    ->name('purchase.update')
    ->can('update purchase');
Route::post('/purchase/cancel/{id}', [PurchaseCancelController::class, 'cancel'])
    ->name('purchase.cancel')
    ->can('delete purchase');
Route::delete('/purchase/delete/{id}', [PurchaseDeleteController::class, 'delete'])
    ->name('purchase.delete')
    ->can('delete purchase');

Route::get('/purchase/product/search', [PurchaseProductSearchController::class, 'search'])
    ->name('purchase.product.search')
    ->middleware('permission:create purchase|update purchase');

Route::get('/purchase/invoice/create/{id}', [PurchaseInvoiceCreateController::class, 'create'])
    ->name('purchase.invoice.create')
    ->can('create purchase');
Route::post('/purchase/invoice/save/{id}', [PurchaseInvoiceSaveController::class, 'save'])
    ->name('purchase.invoice.save')
    ->can('create purchase');
Route::get('/purchase/invoice/show/{id}', [PurchaseInvoiceShowController::class, 'show'])
    ->name('purchase.invoice.show')
    ->can('read purchase');
Route::get('/purchase/invoice/update/{id}', [PurchaseInvoiceEditController::class, 'edit'])
    ->name('purchase.invoice.edit')
    ->can('update purchase');
Route::post('/purchase/invoice/update/{id}', [PurchaseInvoiceUpdateController::class, 'update'])
    ->name('purchase.invoice.update')
    ->can('update purchase');
Route::post('/purchase/invoice/confirm/{id}', [PurchaseInvoiceConfirmController::class, 'confirm'])
    ->name('purchase.invoice.confirm')
    ->can('update purchase');
Route::post('/purchase/invoice/cancel/{id}', [PurchaseInvoiceCancelController::class, 'cancel'])
    ->name('purchase.invoice.cancel')
    ->can('delete purchase');
Route::delete('/purchase/invoice/delete/{id}', [PurchaseInvoiceDeleteController::class, 'delete'])
    ->name('purchase.invoice.delete')
    ->can('delete purchase');
Route::get('/purchase/invoice/attachment/{id}', [PurchaseInvoiceAttachmentController::class, 'download'])
    ->name('purchase.invoice.attachment')
    ->can('read purchase');

Route::get('/purchase/payment/create/{supplier}', [PurchasePaymentCreateController::class, 'create'])
    ->name('purchase.payment.create')
    ->can('pay purchase');
Route::post('/purchase/payment/save/{supplier}', [PurchasePaymentSaveController::class, 'save'])
    ->name('purchase.payment.save')
    ->can('pay purchase');
Route::delete('/purchase/payment/delete/{id}', [PurchasePaymentDeleteController::class, 'delete'])
    ->name('purchase.payment.delete')
    ->can('delete transaction');
