<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Purchase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseEditController extends MainController
{
    public function edit(Request $request, int $id): View
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->findOrFail($id);

        abort_unless($purchase->isOpen(), 409, __('Only open purchase orders can be edited'));

        return view('purchase.purchase', [
            ...PurchaseFormData::for($request->user()->company, $purchase),
            'purchase' => $purchase,
        ]);
    }
}
