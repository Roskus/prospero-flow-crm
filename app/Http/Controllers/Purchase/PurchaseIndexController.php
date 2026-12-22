<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseIndexController extends MainController
{
    public function index(Request $request): View
    {
        $company = $request->user()->company;
        $branches = $company->hasSeveralBranches()
            ? Branch::query()->ofCompany($company->id)->withTrashed()->orderByDesc('is_main')->orderBy('code')->get()
            : collect();

        $filters = [
            'supplier_id' => $request->integer('supplier_id') ?: null,
            'branch_id' => $branches->isNotEmpty() ? ($request->integer('branch_id') ?: null) : null,
            'status' => $request->string('status')->toString() ?: null,
            'search' => $request->string('search')->trim()->toString() ?: null,
            'from' => $request->date('from')?->toDateString(),
            'to' => $request->date('to')?->toDateString(),
        ];

        return view('purchase.index', [
            'purchases' => Purchase::searchByCompany($company->id, $filters)
                ->with(['supplier', 'branch', 'invoices'])
                ->paginate(20)
                ->withQueryString(),
            'branches' => $branches,
            'suppliers' => Supplier::query()->where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }
}
