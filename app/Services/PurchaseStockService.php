<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Purchase\InvoiceItem;
use Illuminate\Validation\ValidationException;

/**
 * Stock and cost of the products of a confirmed supplier invoice, for companies that track stock.
 */
class PurchaseStockService
{
    public function __construct(
        private ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Adds the quantity of each product line to its product stock and sets the product cost from the last line of
     * each product. A product currency without rate keeps its cost.
     */
    public function add(Company $company, Purchase $purchase, PurchaseInvoice $invoice): void
    {
        $lines = $invoice->items()->whereNotNull('product_id')->orderBy('id')->get()->groupBy('product_id');

        foreach ($lines as $productId => $productLines) {
            $product = Product::withTrashed()->where('company_id', $company->id)->whereKey($productId)->lockForUpdate()->first();

            if ($product === null) {
                continue;
            }

            $quantity = $productLines->reduce(fn (string $sum, InvoiceItem $line): string => bcadd($sum, (string) $line->quantity, 3), '0');
            $product->quantity = (int) $product->quantity + (int) floor((float) $quantity);

            $cost = $this->productCost($company, $purchase, $invoice, $product, $productLines->last());
            if ($cost !== null) {
                $product->cost = (float) $cost;
            }

            $product->save();
        }
    }

    /**
     * Takes out of the stock the quantities a confirmation added. Stock is unsigned, so it stops at zero.
     */
    public function remove(PurchaseInvoice $invoice): void
    {
        $lines = $invoice->items()->whereNotNull('product_id')->get()->groupBy('product_id');

        foreach ($lines as $productId => $productLines) {
            $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->first();

            if ($product === null) {
                continue;
            }

            $quantity = (int) floor((float) $productLines->reduce(fn (string $sum, InvoiceItem $line): string => bcadd($sum, (string) $line->quantity, 3), '0'));
            $product->quantity = max(0, (int) $product->quantity - $quantity);
            $product->save();
        }
    }

    /**
     * Net unit cost of the line in the product currency, rounded to 2 decimals, or null when the company has no rate
     * for the product currency.
     */
    private function productCost(Company $company, Purchase $purchase, PurchaseInvoice $invoice, Product $product, InvoiceItem $line): ?string
    {
        $net = $line->netUnitCost();
        $productCurrency = strtoupper((string) ($product->currency ?: $company->currency));

        if ($productCurrency === strtoupper($purchase->currency)) {
            return ExchangeRateService::round($net);
        }

        try {
            $productRate = $this->exchangeRateService->rate($company, $productCurrency);
        } catch (ValidationException) {
            return null;
        }

        return ExchangeRateService::round(bcdiv(bcmul($net, (string) $invoice->exchange_rate, 10), $productRate, 10));
    }
}
