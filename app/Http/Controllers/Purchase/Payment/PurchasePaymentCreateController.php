<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Payment;

use App\Http\Controllers\MainController;
use App\Models\Bank\Account;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchasePaymentCreateController extends MainController
{
    /**
     * Lists every open invoice of the supplier; the invoice or order the form was opened from is preselected.
     */
    public function create(Request $request, int $supplier): View
    {
        $company = $request->user()->company;
        $supplier = Supplier::withTrashed()->where('company_id', $company->id)->findOrFail($supplier);

        $invoices = PurchaseInvoice::query()
            ->ofCompany($company->id)
            ->whereIn('status', PurchaseInvoice::OPEN_STATUSES)
            ->whereHas('purchase', fn ($query) => $query->where('supplier_id', $supplier->id))
            ->with('purchase')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        $selectedInvoiceId = $request->integer('invoice') ?: null;
        $selectedPurchaseId = $request->integer('purchase') ?: null;
        $preselected = $invoices
            ->filter(fn (PurchaseInvoice $invoice): bool => $invoice->id === $selectedInvoiceId || $invoice->purchase_id === $selectedPurchaseId)
            ->pluck('id')
            ->all();

        return view('purchase.payment', [
            'supplier' => $supplier,
            'invoicesByOrder' => $invoices->groupBy('purchase_id'),
            'preselected' => $preselected,
            'currency' => (string) ($invoices->firstWhere('id', $preselected[0] ?? null)?->purchase->currency ?? $invoices->first()?->purchase->currency ?? $company->currency),
            'accounts' => Account::query()->where('company_id', $company->id)->orderBy('account_name')->get(),
            'categories' => Category::query()->where('company_id', $company->id)->orderBy('name')->get(),
            'currencies' => $company->usableCurrencies($invoices->map(fn (PurchaseInvoice $invoice): string => $invoice->purchase->currency)->unique()->values()->all()),
        ]);
    }
}
