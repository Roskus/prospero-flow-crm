<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseInvoiceDeleteController extends MainController
{
    public function delete(Request $request, int $id, PurchaseService $purchaseService): RedirectResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseService->deleteInvoice($invoice);

        return redirect()->route('purchase.show', $invoice->purchase_id)
            ->with(['status' => 'success', 'message' => __('Supplier invoice deleted')]);
    }
}
