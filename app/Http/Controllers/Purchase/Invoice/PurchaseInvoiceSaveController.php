<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchaseInvoiceSaveRequest;
use App\Models\Purchase;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PurchaseInvoiceSaveController extends MainController
{
    public function save(PurchaseInvoiceSaveRequest $request, int $id, PurchaseInvoiceService $purchaseInvoiceService): RedirectResponse
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $invoice = DB::transaction(function () use ($request, $purchase, $purchaseInvoiceService) {
            $invoice = $purchaseInvoiceService->saveInvoice($purchase, $request->invoiceData());

            return $request->boolean('confirm') ? $purchaseInvoiceService->confirmInvoice($invoice) : $invoice;
        });

        return redirect()->route('purchase.invoice.show', $invoice->id)
            ->with(['status' => 'success', 'message' => __('Supplier invoice saved')]);
    }
}
