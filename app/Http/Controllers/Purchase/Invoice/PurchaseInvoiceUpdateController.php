<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchaseInvoiceSaveRequest;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PurchaseInvoiceUpdateController extends MainController
{
    public function update(PurchaseInvoiceSaveRequest $request, int $id, PurchaseInvoiceService $purchaseInvoiceService): RedirectResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany($request->user()->company_id)->with('purchase')->findOrFail($id);

        DB::transaction(function () use ($request, $invoice, $purchaseInvoiceService): void {
            $saved = $purchaseInvoiceService->saveInvoice($invoice->purchase, $request->invoiceData(), $invoice);

            if ($request->boolean('confirm')) {
                $purchaseInvoiceService->confirmInvoice($saved);
            }
        });

        return redirect()->route('purchase.invoice.show', $invoice->id)
            ->with(['status' => 'success', 'message' => __('Supplier invoice saved')]);
    }
}
