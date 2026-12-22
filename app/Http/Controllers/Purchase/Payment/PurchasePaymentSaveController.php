<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Payment;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchasePaymentRequest;
use App\Models\Supplier;
use App\Services\PurchasePaymentService;
use Illuminate\Http\RedirectResponse;

class PurchasePaymentSaveController extends MainController
{
    public function save(PurchasePaymentRequest $request, int $supplier, PurchasePaymentService $purchasePaymentService): RedirectResponse
    {
        $supplier = Supplier::withTrashed()->where('company_id', $request->user()->company_id)->findOrFail($supplier);

        $payment = $purchasePaymentService->register($supplier, $request->paymentData());
        $firstInvoice = $payment->purchaseInvoices->first();

        return redirect()->route('purchase.show', $firstInvoice->purchase_id)
            ->with(['status' => 'success', 'message' => __('Supplier payment registered')]);
    }
}
