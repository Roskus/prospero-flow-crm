<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchaseInvoiceSaveRequest;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PurchaseInvoiceUpdateController extends MainController
{
    public function update(PurchaseInvoiceSaveRequest $request, int $id, PurchaseService $purchaseService): RedirectResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany($request->user()->company_id)->with('purchase')->findOrFail($id);

        DB::transaction(function () use ($request, $invoice, $purchaseService): void {
            $saved = $purchaseService->saveInvoice($invoice->purchase, $request->invoiceData(), $invoice);

            if ($request->boolean('confirm')) {
                $purchaseService->confirmInvoice($saved);
            }
        });

        return redirect()->route('purchase.invoice.show', $invoice->id)
            ->with(['status' => 'success', 'message' => __('Supplier invoice saved')]);
    }
}
