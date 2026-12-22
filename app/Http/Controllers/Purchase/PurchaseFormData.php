<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/**
 * Select options shared by the create and edit forms of a purchase order.
 */
final class PurchaseFormData
{
    /**
     * The order being edited keeps its supplier, branch and currency among the options even after they are deleted
     * or the currency loses its rate, so saving it does not silently change them.
     *
     * @return array{suppliers: Collection<int, Supplier>, branches: Collection<int, Branch>, currencies: Collection<int, mixed>}
     */
    public static function for(Company $company, ?Purchase $purchase = null): array
    {
        $suppliers = Supplier::query()->where('company_id', $company->id)->orderBy('name')->get(['id', 'name']);
        if ($purchase !== null && ! $suppliers->contains('id', $purchase->supplier_id)) {
            $suppliers->push(Supplier::withTrashed()->where('company_id', $company->id)->findOrFail($purchase->supplier_id, ['id', 'name']));
        }

        $branches = collect();
        if ($company->hasSeveralBranches()) {
            $branches = Branch::query()->ofCompany($company->id)->orderByDesc('is_main')->orderBy('code')->get();

            if ($purchase !== null && ! $branches->contains('id', $purchase->branch_id)) {
                $branches->push(Branch::withTrashed()->ofCompany($company->id)->findOrFail($purchase->branch_id));
            }
        }

        return [
            'suppliers' => $suppliers,
            'branches' => $branches,
            'currencies' => $company->usableCurrencies($purchase !== null ? [$purchase->currency] : []),
        ];
    }
}
