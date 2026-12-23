<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Purchase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseCreateController extends MainController
{
    public function create(Request $request): View
    {
        $user = $request->user();

        return view('purchase.purchase', [
            ...PurchaseFormData::for($user->company),
            'purchase' => new Purchase([
                'supplier_id' => $request->integer('supplier_id') ?: null,
                'branch_id' => $user->currentBranch()?->id,
                'order_date' => today(),
                'currency' => strtoupper((string) $user->company->currency),
            ]),
        ]);
    }
}
