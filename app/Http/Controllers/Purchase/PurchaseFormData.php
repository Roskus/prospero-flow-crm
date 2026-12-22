<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/**
 * Select options shared by the create and edit forms of a purchase order.
 */
final class PurchaseFormData
{
    /**
     * @return array{suppliers: Collection<int, Supplier>, branches: Collection<int, Branch>, currencies: Collection<int, mixed>}
     */
    public static function for(Company $company): array
    {
        return [
            'suppliers' => Supplier::query()->where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'branches' => $company->hasSeveralBranches()
                ? Branch::query()->ofCompany($company->id)->orderByDesc('is_main')->orderBy('code')->get()
                : collect(),
            'currencies' => $company->usableCurrencies(),
        ];
    }
}
