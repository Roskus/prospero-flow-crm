<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchaseSaveRequest;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;

class PurchaseSaveController extends MainController
{
    public function save(PurchaseSaveRequest $request, PurchaseOrderService $purchaseOrderService): RedirectResponse
    {
        $purchase = $purchaseOrderService->saveOrder($request->user()->company, $request->validated());

        return redirect()->route('purchase.show', $purchase->id)
            ->with(['status' => 'success', 'message' => __('Purchase order saved')]);
    }
}
