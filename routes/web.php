<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LockController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\UnlockController;
use App\Http\Controllers\Campaign\CampaignOpenController;
use App\Http\Controllers\EmailTemplate\EmailTemplateIndexController;
use App\Http\Controllers\MainController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\Permission\PermissionIndexController;
use App\Http\Controllers\Permission\PermissionSaveController;
use App\Http\Controllers\Profile\ProfileSaveController;
use App\Http\Controllers\Profile\ProfileUpdateController;
use App\Http\Controllers\Region\RegionGetAjaxController;
use App\Http\Controllers\Report\ReportAnnualSaleController;
use App\Http\Controllers\Report\ReportAnnualSalePdfController;
use App\Http\Controllers\Report\ReportEmailController;
use App\Http\Controllers\Report\ReportHoursController;
use App\Http\Controllers\Report\ReportHoursCsvController;
use App\Http\Controllers\Report\ReportIndexController;
use App\Http\Controllers\Report\ReportSaleController;
use App\Http\Controllers\Report\ReportSalePdfController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\Transaction\TransactionAttachmentDeleteController;
use App\Http\Controllers\Transaction\TransactionCreateController;
use App\Http\Controllers\Transaction\TransactionDeleteController;
use App\Http\Controllers\Transaction\TransactionIndexController;
use App\Http\Controllers\Transaction\TransactionSaveController;
use App\Http\Controllers\Transaction\TransactionUpdateController;
use App\Http\Controllers\Unsubscribe\UnsubscribeSaveController;
use App\Http\Controllers\Unsubscribe\UnsubscribeUpdateController;
use App\Http\Controllers\WebForm\WebFormIndexController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded from bootstrap/app.php and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', [MainController::class, 'dashboard']);
// PWA - Progressive Web App
Route::get('/manifest', [ManifestController::class, 'renderWebManifest'])
    ->name('manifest');

// Campaign open tracking image, loaded by mail clients without a session; only the path is signed so it works behind any host
Route::get('/campaign/open/{recipient}', [CampaignOpenController::class, 'open'])
    ->whereNumber('recipient')
    ->middleware('signed:relative')
    ->name('campaign.open');

Auth::routes(['register' => env('APP_ENV') != 'production']);

Route::get('/lock', [LockController::class, 'index']);
Route::post('/unlock', [UnlockController::class, 'unlock'])->name('unlock');

Route::middleware('auth')->group(function () {
    Route::get('/password/change', [PasswordChangeController::class, 'showForm'])->name('password.change.form');
    Route::post('/password/change', [PasswordChangeController::class, 'update'])->name('password.change.update');
});

// Important use require insted of require_once for test loading.

// Order
require __DIR__.'/module/order.php';

// Invoice
require __DIR__.'/module/invoice.php';

// Product
require __DIR__.'/module/product.php';

// Brand
require __DIR__.'/module/brand.php';

// Lead
require __DIR__.'/module/lead.php';

// Customer
require __DIR__.'/module/customer.php';

// Category
require __DIR__.'/module/category.php';

// Company
require __DIR__.'/module/company.php';

// Branch
require __DIR__.'/module/branch.php';

// Currency
require __DIR__.'/module/currency.php';

// Contact
require __DIR__.'/module/contact.php';

// Transaction
require __DIR__.'/module/transaction_category.php';

Route::get('/accounting', [TransactionIndexController::class, 'index'])->can('read transaction');
Route::get('/transaction/create', [TransactionCreateController::class, 'create'])->can('create transaction');
Route::get('/transaction/edit/{id}', [TransactionUpdateController::class, 'update'])->can('update transaction');
Route::post('/transaction/save', [TransactionSaveController::class, 'save'])->can('create transaction')->can('update transaction');
Route::delete('/transaction/delete/{id}', [TransactionDeleteController::class, 'delete'])->can('delete transaction');
Route::delete('/transaction/attachment/{id}', [TransactionAttachmentDeleteController::class, 'delete'])->can('update transaction');

// Supplier invoices (read by the crm:supplier-invoice:process cron, validated into expenses)
require __DIR__.'/module/supplier_invoice.php';

// User
require __DIR__.'/module/user.php';

// Profile
Route::get('/profile', [ProfileUpdateController::class, 'update']);
Route::post('/profile/save', [ProfileSaveController::class, 'save']);

Route::get('/setting', [SettingController::class, 'index'])->middleware('permission:read company|update company');
Route::redirect('/home', '/');

// Calendar
require __DIR__.'/module/calendar.php';

// Email
require __DIR__.'/module/email.php';

// Email template
Route::match(['get', 'post'], '/email-template',
    [EmailTemplateIndexController::class, 'index']);

// Campaign
require __DIR__.'/module/campaign.php';

// Supplier
require __DIR__.'/module/supplier.php';

// Ticket
require __DIR__.'/module/ticket.php';

// Inventory: vehicles, machinery and devices
require __DIR__.'/module/asset.php';

// Mobile carriers (inventory catalog)
require __DIR__.'/module/carrier.php';

// Regions
Route::get('ajax/region/{country}', [RegionGetAjaxController::class, 'index']);

// Report
Route::get('/report', [ReportIndexController::class, 'index'])->middleware('permission:read report|read hours report|manage own timesheet');
Route::get('/report/sale', [ReportSaleController::class, 'index'])->can('read sales report');
Route::get('/report/sale/pdf', [ReportSalePdfController::class, 'download'])->can('read sales report');
Route::get('/report/sale/annual', [ReportAnnualSaleController::class, 'index'])->can('read sales report');
Route::get('/report/sale/annual/pdf', [ReportAnnualSalePdfController::class, 'download'])->can('read sales report');
Route::get('/report/email', [ReportEmailController::class, 'index'])->can('read report');
Route::get('/report/hours', [ReportHoursController::class, 'index'])->middleware('permission:read hours report|manage own timesheet');
Route::get('/report/hours/csv', [ReportHoursCsvController::class, 'download'])->middleware('permission:read hours report|manage own timesheet');

// Web-form
Route::get('/web-form', [WebFormIndexController::class, 'index']);

// Notifications
require __DIR__.'/module/notification.php';

// Unsubscribe
Route::get('/unsubscribe', [UnsubscribeUpdateController::class, 'update']);
Route::post('/unsubscribe/save', [UnsubscribeSaveController::class, 'save'])->middleware('throttle:5,1');

// Permission
Route::get('/permission', [PermissionIndexController::class, 'index']);
Route::post('/permission', [PermissionSaveController::class, 'save']);

// Bank
require __DIR__.'/module/bank.php';

// Bank account
require __DIR__.'/module/bank_account.php';

// Payroll
require __DIR__.'/module/payroll.php';

// RRHH
require __DIR__.'/module/rrhh.php';
