<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Services\PurchaseInvoiceService;
use App\Services\PurchaseOrderService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A company with a branch and a supplier, and helpers to save, confirm and check purchase orders and invoices.
 */
abstract class PurchaseServiceTestCase extends TestCase
{
    protected PurchaseOrderService $orderService;

    protected PurchaseInvoiceService $invoiceService;

    protected Company $company;

    protected Branch $branch;

    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orderService = app(PurchaseOrderService::class);
        $this->invoiceService = app(PurchaseInvoiceService::class);
        $this->company = Company::factory()->create(['currency' => 'EUR']);
        $this->branch = Branch::factory()->forCompany($this->company)->create(['name' => 'Centro']);
        $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Acme']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function saveOrder(array $data = []): Purchase
    {
        return $this->orderService->saveOrder($this->company, [
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branch->id,
            'reference' => fake()->unique()->bothify('PO-####'),
            'order_date' => today()->toDateString(),
            ...$data,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>|null  $items
     */
    protected function saveInvoice(Purchase $purchase, string $number, ?array $items = null): PurchaseInvoice
    {
        return $this->invoiceService->saveInvoice($purchase, [
            'supplier_invoice_number' => $number,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'items' => $items ?? [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
        ]);
    }

    protected function confirm(PurchaseInvoice $invoice): PurchaseInvoice
    {
        return $this->invoiceService->confirmInvoice($invoice)->fresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function product(array $attributes = []): Product
    {
        return Product::factory()->create(['company_id' => $this->company->id, 'currency' => 'EUR', ...$attributes]);
    }

    protected function expectValidationErrorOn(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail('A validation error on '.$field.' was expected');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
