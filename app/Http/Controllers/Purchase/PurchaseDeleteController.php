<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Purchase;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseDeleteController extends MainController
{
    public function delete(Request $request, int $id, PurchaseService $purchaseService): RedirectResponse
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        $purchaseService->deleteOrder($purchase);

        return redirect()->route('purchase.index')
            ->with(['status' => 'success', 'message' => __('Purchase order deleted')]);
    }
}
