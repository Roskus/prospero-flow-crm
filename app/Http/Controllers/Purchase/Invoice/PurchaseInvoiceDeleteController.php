<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseInvoiceDeleteController extends MainController
{
    public function delete(Request $request, int $id, PurchaseInvoiceService $purchaseInvoiceService): RedirectResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseInvoiceService->deleteInvoice($invoice);

        return redirect()->route('purchase.show', $invoice->purchase_id)
            ->with(['status' => 'success', 'message' => __('Supplier invoice deleted')]);
    }
}
