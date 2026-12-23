<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\MainController;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Product autocomplete of the supplier invoice lines: name, codes, last cost and tax of the company products.
 */
class PurchaseProductSearchController extends MainController
{
    public function search(Request $request): JsonResponse
    {
        $products = (new Product)->searchByCompany((int) $request->user()->company_id, $request->string('term')->trim()->toString())
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'sku', 'barcode', 'cost', 'tax', 'currency']);

        return response()->json($products->map(fn (Product $product): array => [
            'id' => $product->id,
            'label' => trim($product->name.' '.implode(' · ', $product->identifierCodes())),
            'value' => $product->name,
            'cost' => $product->cost,
            'tax' => $product->tax,
            'currency' => strtoupper((string) $product->currency),
        ]));
    }
}
