<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'branch_id' => fn (array $attributes) => Branch::query()->where('company_id', $attributes['company_id'])->value('id')
                ?? Branch::factory()->forCompany($attributes['company_id']),
            'supplier_id' => fn (array $attributes) => Supplier::factory()->state(['company_id' => $attributes['company_id']]),
            'reference' => fake()->unique()->bothify('PO-####'),
            'order_date' => today()->toDateString(),
            'currency' => 'EUR',
            'status' => Purchase::OPEN,
        ];
    }

    public function forCompany(Company|int $company): static
    {
        return $this->state(['company_id' => $company instanceof Company ? $company->id : $company]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => Purchase::CANCELLED]);
    }
}
