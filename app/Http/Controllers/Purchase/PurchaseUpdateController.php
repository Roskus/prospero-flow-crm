<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchaseSaveRequest;
use App\Models\Purchase;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;

class PurchaseUpdateController extends MainController
{
    public function update(PurchaseSaveRequest $request, int $id, PurchaseOrderService $purchaseOrderService): RedirectResponse
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseOrderService->saveOrder($request->user()->company, $request->validated(), $purchase);

        return redirect()->route('purchase.show', $purchase->id)
            ->with(['status' => 'success', 'message' => __('Purchase order saved')]);
    }
}
