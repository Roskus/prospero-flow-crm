<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Purchase;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseShowController extends MainController
{
    public function show(Request $request, int $id): View
    {
        $purchase = Purchase::query()
            ->ofCompany($request->user()->company_id)
            ->with(['supplier', 'branch', 'invoices' => fn ($query) => $query->orderBy('issue_date')->orderBy('id')])
            ->findOrFail($id);

        return view('purchase.show', [
            'purchase' => $purchase,
            'companyCurrency' => strtoupper((string) $request->user()->company->currency),
        ]);
    }
}
