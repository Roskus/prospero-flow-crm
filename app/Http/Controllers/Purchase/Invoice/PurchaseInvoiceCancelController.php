<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseInvoiceCancelController extends MainController
{
    public function cancel(Request $request, int $id, PurchaseInvoiceService $purchaseInvoiceService): RedirectResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseInvoiceService->cancelInvoice($invoice);

        return redirect()->route('purchase.invoice.show', $invoice->id)
            ->with(['status' => 'success', 'message' => __('Supplier invoice cancelled')]);
    }
}
