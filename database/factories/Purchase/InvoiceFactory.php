<?php

declare(strict_types=1);

namespace Database\Factories\Purchase;

use App\Models\Purchase;
use App\Models\Purchase\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'purchase_id' => Purchase::factory(),
            'supplier_invoice_number' => fake()->unique()->numerify('########'),
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'exchange_rate' => 1,
            'subtotal' => 100,
            'tax' => 0,
            'total' => 100,
            'paid_amount' => 0,
            'status' => Invoice::DRAFT,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(['status' => Invoice::CONFIRMED, 'confirmed_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => Invoice::CANCELLED, 'cancelled_at' => now()]);
    }

    /**
     * An invoice of the given total, without taxes.
     */
    public function total(string|float|int $total): static
    {
        return $this->state(['subtotal' => $total, 'tax' => 0, 'total' => $total]);
    }
}
