<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Http\Requests\Purchase\PurchaseSaveRequest;
use App\Models\Purchase;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;

class PurchaseUpdateController extends MainController
{
    public function update(PurchaseSaveRequest $request, int $id, PurchaseService $purchaseService): RedirectResponse
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseService->saveOrder($request->user()->company, $request->validated(), $purchase);

        return redirect()->route('purchase.show', $purchase->id)
            ->with(['status' => 'success', 'message' => __('Purchase order saved')]);
    }
}
