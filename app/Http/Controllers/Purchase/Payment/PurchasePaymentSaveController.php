<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Payment;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchasePaymentRequest;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;

class PurchasePaymentSaveController extends MainController
{
    public function save(PurchasePaymentRequest $request, int $supplier, PurchaseService $purchaseService): RedirectResponse
    {
        $supplier = Supplier::withTrashed()->where('company_id', $request->user()->company_id)->findOrFail($supplier);

        $payment = $purchaseService->registerPayment($supplier, $request->paymentData());
        $firstInvoice = $payment->purchaseInvoices->first();

        return redirect()->route('purchase.show', $firstInvoice->purchase_id)
            ->with(['status' => 'success', 'message' => __('Supplier payment registered')]);
    }
}
