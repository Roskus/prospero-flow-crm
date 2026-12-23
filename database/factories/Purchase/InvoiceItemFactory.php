<?php

declare(strict_types=1);

namespace Database\Factories\Purchase;

use App\Models\Purchase\Invoice;
use App\Models\Purchase\InvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceItem>
 */
class InvoiceItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'purchase_invoice_id' => Invoice::factory(),
            'product_id' => null,
            'description' => fake()->words(3, true),
            'quantity' => 1,
            'unit_cost' => 100,
            'discount' => 0,
            'tax' => 0,
            'subtotal' => 100,
            'tax_amount' => 0,
            'total' => 100,
        ];
    }
}
