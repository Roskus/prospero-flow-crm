<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseInvoiceShowController extends MainController
{
    public function show(Request $request, int $id): View
    {
        $invoice = PurchaseInvoice::query()
            ->ofCompany($request->user()->company_id)
            ->with(['purchase.supplier', 'purchase.branch', 'items.product'])
            ->findOrFail($id);

        return view('purchase.invoice.show', [
            'invoice' => $invoice,
            'purchase' => $invoice->purchase,
            'payments' => $invoice->payments()->with('bankAccount')->orderBy('payment_date')->orderBy('transaction.id')->get(),
            'companyCurrency' => strtoupper((string) $request->user()->company->currency),
        ]);
    }
}
