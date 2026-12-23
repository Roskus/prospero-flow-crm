<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Purchase;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseCancelController extends MainController
{
    public function cancel(Request $request, int $id, PurchaseOrderService $purchaseOrderService): RedirectResponse
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseOrderService->cancelOrder($purchase);

        return redirect()->route('purchase.show', $purchase->id)
            ->with(['status' => 'success', 'message' => __('Purchase order cancelled')]);
    }
}
