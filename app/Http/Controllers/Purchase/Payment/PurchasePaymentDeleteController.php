<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Payment;

use App\Http\Controllers\MainController;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchasePaymentDeleteController extends MainController
{
    /**
     * Deletes a supplier payment of the user's company; the transaction observer reopens every invoice it settled.
     */
    public function delete(Request $request, int $id): RedirectResponse
    {
        $payment = Transaction::query()
            ->where('company_id', $request->user()->company_id)
            ->whereHas('purchaseInvoices')
            ->findOrFail($id);

        $invoiceId = $request->integer('invoice') ?: $payment->purchaseInvoices()->value('purchase_invoice.id');
        DB::transaction(fn () => $payment->deleteOrFail());

        return redirect()->route('purchase.invoice.show', $invoiceId)
            ->with(['status' => 'success', 'message' => __('Supplier payment deleted')]);
    }
}
