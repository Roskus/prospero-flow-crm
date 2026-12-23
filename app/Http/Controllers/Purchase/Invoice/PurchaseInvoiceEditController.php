<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseInvoiceEditController extends MainController
{
    public function edit(Request $request, int $id): View
    {
        $invoice = PurchaseInvoice::query()
            ->ofCompany($request->user()->company_id)
            ->with(['purchase.supplier', 'items.product'])
            ->findOrFail($id);

        abort_unless($invoice->isDraft(), 409, __('Only draft invoices can be edited'));

        return view('purchase.invoice.invoice', [
            'purchase' => $invoice->purchase,
            'invoice' => $invoice,
            'companyCurrency' => strtoupper((string) $request->user()->company->currency),
        ]);
    }
}
