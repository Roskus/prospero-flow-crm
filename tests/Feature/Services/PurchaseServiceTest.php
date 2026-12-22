<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PurchaseServiceTest extends TestCase
{
    private PurchaseService $purchaseService;

    private Company $company;

    private Branch $branch;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purchaseService = app(PurchaseService::class);
        $this->company = Company::factory()->create(['currency' => 'EUR']);
        $this->branch = Branch::factory()->forCompany($this->company)->create(['name' => 'Centro']);
        $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Acme']);
    }

    #[Test]
    public function an_order_is_saved_open_with_its_values(): void
    {
        $purchase = $this->saveOrder(['reference' => 'PO-0037', 'order_date' => '2026-12-20', 'notes' => 'Urgent']);

        $this->assertSame(Purchase::OPEN, $purchase->status);
        $this->assertSame($this->company->id, $purchase->company_id);
        $this->assertSame($this->supplier->id, $purchase->supplier_id);
        $this->assertSame($this->branch->id, $purchase->branch_id);
        $this->assertSame('PO-0037', $purchase->reference);
        $this->assertSame('2026-12-20', $purchase->order_date->toDateString());
        $this->assertSame('EUR', $purchase->currency);
    }

    #[Test]
    public function the_reference_is_required_while_the_company_requires_it(): void
    {
        $this->expectValidationErrorOn('reference', fn () => $this->saveOrder(['reference' => '']));
    }

    #[Test]
    public function the_reference_is_optional_when_the_company_does_not_require_it(): void
    {
        $this->company->update(['require_purchase_reference' => false]);

        $purchase = $this->saveOrder(['reference' => '']);

        $this->assertNull($purchase->reference);
    }

    #[Test]
    public function the_reference_is_unique_per_supplier_among_orders_not_cancelled(): void
    {
        $this->saveOrder(['reference' => 'PO-0037']);

        $this->expectValidationErrorOn('reference', fn () => $this->saveOrder(['reference' => 'PO-0037']));
    }

    #[Test]
    public function another_supplier_or_a_cancelled_order_can_reuse_a_reference(): void
    {
        $cancelled = $this->saveOrder(['reference' => 'PO-0037']);
        $this->purchaseService->cancelOrder($cancelled);
        $other = Supplier::factory()->create(['company_id' => $this->company->id]);

        $this->saveOrder(['reference' => 'PO-0037']);
        $this->saveOrder(['reference' => 'PO-0037', 'supplier_id' => $other->id]);

        $this->assertSame(3, Purchase::query()->ofCompany($this->company->id)->where('reference', 'PO-0037')->count());
    }

    #[Test]
    public function a_supplier_of_another_company_is_refused(): void
    {
        $foreign = Supplier::factory()->create(['company_id' => Company::factory()->create()->id]);

        $this->expectException(ModelNotFoundException::class);

        $this->saveOrder(['supplier_id' => $foreign->id]);
    }

    #[Test]
    public function estimates_are_stored_and_compared_with_the_invoiced_total(): void
    {
        $purchase = $this->saveOrder(['estimated_goods_amount' => '12.10', 'estimated_shipping_amount' => '9.08']);
        $this->saveInvoice($purchase, '23088791', [['description' => 'Book', 'quantity' => 1, 'unit_cost' => 22, 'discount' => 45]]);
        $this->saveInvoice($purchase, '23088924', [['description' => 'Shipping and handling', 'quantity' => 1, 'unit_cost' => '10.50']]);

        $purchase->load('invoices');

        $this->assertSame('21.18', $purchase->estimatedTotal());
        $this->assertSame('22.60', $purchase->invoicedTotal());
        $this->assertSame('1.42', $purchase->estimateDifference());
    }

    #[Test]
    public function an_order_without_estimates_has_no_difference(): void
    {
        $purchase = $this->saveOrder();

        $this->assertFalse($purchase->hasEstimate());
        $this->assertNull($purchase->estimateDifference());
    }

    #[Test]
    public function a_line_with_a_supplier_discount_is_rounded(): void
    {
        $invoice = $this->saveInvoice($this->saveOrder(), '23088791', [['description' => 'Book', 'quantity' => 1, 'unit_cost' => 22, 'discount' => 45]]);

        $this->assertSame('12.10', $invoice->items->first()->subtotal);
        $this->assertSame('12.10', $invoice->total);
    }

    #[Test]
    public function taxes_are_added_to_the_line_subtotal(): void
    {
        $invoice = $this->saveInvoice($this->saveOrder(), 'A-1', [['description' => 'Box', 'quantity' => 10, 'unit_cost' => 5, 'discount' => 10, 'tax' => 21]]);
        $line = $invoice->items->first();

        $this->assertSame('45.00', $line->subtotal);
        $this->assertSame('9.45', $line->tax_amount);
        $this->assertSame('54.45', $line->total);
        $this->assertSame('54.45', $invoice->total);
    }

    #[Test]
    public function the_invoice_number_is_unique_per_supplier_among_invoices_not_cancelled(): void
    {
        $this->confirm($this->saveInvoice($this->saveOrder(), '23088791'));

        $this->expectValidationErrorOn('supplier_invoice_number', fn () => $this->saveInvoice($this->saveOrder(), '23088791'));
    }

    #[Test]
    public function a_cancelled_invoice_number_can_be_reused(): void
    {
        $purchase = $this->saveOrder();
        $this->purchaseService->cancelInvoice($this->saveInvoice($purchase, '123'));

        $invoice = $this->saveInvoice($purchase, '123');

        $this->assertSame(PurchaseInvoice::DRAFT, $invoice->status);
    }

    #[Test]
    public function another_supplier_can_have_the_same_invoice_number(): void
    {
        $this->saveInvoice($this->saveOrder(), '123');
        $other = Supplier::factory()->create(['company_id' => $this->company->id]);

        $invoice = $this->saveInvoice($this->saveOrder(['supplier_id' => $other->id]), '123');

        $this->assertSame('123', $invoice->supplier_invoice_number);
    }

    #[Test]
    public function the_due_date_cannot_be_earlier_than_the_issue_date(): void
    {
        $this->expectValidationErrorOn('due_date', fn () => $this->purchaseService->saveInvoice($this->saveOrder(), [
            'supplier_invoice_number' => '1',
            'issue_date' => '2026-12-10',
            'due_date' => '2026-12-01',
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 1]],
        ]));
    }

    #[Test]
    public function a_line_needs_a_product_or_a_description(): void
    {
        $this->expectValidationErrorOn('items.0.description', fn () => $this->saveInvoice($this->saveOrder(), '1', [['quantity' => 1, 'unit_cost' => 1]]));
    }

    #[Test]
    public function a_product_of_another_company_is_refused(): void
    {
        $foreign = Product::factory()->create(['company_id' => Company::factory()->create()->id]);

        $this->expectValidationErrorOn('items.0.product_id', fn () => $this->saveInvoice($this->saveOrder(), '1', [['product_id' => $foreign->id, 'quantity' => 1, 'unit_cost' => 1]]));
    }

    #[Test]
    public function a_product_line_takes_the_product_name_as_description(): void
    {
        $product = $this->product(['name' => 'How not to hurt']);

        $invoice = $this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 1]]);

        $this->assertSame('How not to hurt', $invoice->items->first()->description);
    }

    #[Test]
    public function a_confirmed_invoice_cannot_be_edited(): void
    {
        $purchase = $this->saveOrder();
        $invoice = $this->confirm($this->saveInvoice($purchase, '1'));

        $this->expectValidationErrorOn('invoice', fn () => $this->purchaseService->saveInvoice($purchase, ['items' => [['description' => 'Other', 'quantity' => 1, 'unit_cost' => 1]]], $invoice));
    }

    #[Test]
    public function a_cancelled_order_cannot_receive_invoices(): void
    {
        $purchase = $this->saveOrder();
        $this->purchaseService->cancelOrder($purchase);

        $this->expectValidationErrorOn('purchase', fn () => $this->saveInvoice($purchase, '1'));
    }

    #[Test]
    public function confirming_adds_stock_and_sets_the_cost_when_the_company_tracks_stock(): void
    {
        $product = $this->product(['quantity' => 3, 'cost' => 1, 'currency' => 'EUR']);

        $this->confirm($this->saveInvoice($this->saveOrder(), '1', [
            ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 22, 'discount' => 45],
            ['description' => 'Shipping', 'quantity' => 1, 'unit_cost' => 9.08],
        ]));

        $product->refresh();
        $this->assertSame(13, (int) $product->quantity);
        $this->assertEquals(12.10, (float) $product->cost);
    }

    #[Test]
    public function the_last_line_of_a_product_sets_its_cost(): void
    {
        $product = $this->product(['quantity' => 0, 'currency' => 'EUR']);

        $this->confirm($this->saveInvoice($this->saveOrder(), '1', [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 5],
            ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 4],
        ]));

        $product->refresh();
        $this->assertSame(3, (int) $product->quantity);
        $this->assertEquals(4, (float) $product->cost);
    }

    #[Test]
    public function confirming_does_not_touch_products_when_the_company_does_not_track_stock(): void
    {
        $this->company->update(['track_stock' => false]);
        $product = $this->product(['quantity' => 3, 'cost' => 1]);

        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 5]]));

        $product->refresh();
        $this->assertSame(3, (int) $product->quantity);
        $this->assertEquals(1, (float) $product->cost);
        $this->assertFalse($invoice->stock_applied);
    }

    #[Test]
    public function the_cost_is_converted_to_the_product_currency(): void
    {
        $this->company->update(['currency' => 'ARS']);
        $this->company->currencyRates()->create(['currency' => 'USD', 'conversion_rate' => 1200]);
        $product = $this->product(['quantity' => 0, 'currency' => 'ARS']);

        $this->confirm($this->purchaseService->saveInvoice($this->saveOrder(['currency' => 'USD']), [
            'supplier_invoice_number' => '1',
            'exchange_rate' => 1200,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 2]],
        ]));

        $this->assertEquals(2400, (float) $product->fresh()->cost);
    }

    #[Test]
    public function a_product_currency_without_rate_keeps_its_cost(): void
    {
        $product = $this->product(['quantity' => 0, 'cost' => 7, 'currency' => 'JPY']);

        $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 3]]));

        $product->refresh();
        $this->assertSame(2, (int) $product->quantity);
        $this->assertEquals(7, (float) $product->cost);
    }

    #[Test]
    public function cancelling_takes_back_the_stock_but_keeps_the_cost(): void
    {
        $product = $this->product(['quantity' => 3, 'currency' => 'EUR']);
        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 5]]));

        $this->purchaseService->cancelInvoice($invoice);

        $product->refresh();
        $this->assertSame(3, (int) $product->quantity);
        $this->assertEquals(5, (float) $product->cost);
        $this->assertSame(PurchaseInvoice::CANCELLED, $invoice->fresh()->status);
    }

    #[Test]
    public function cancelling_reverts_the_stock_even_after_tracking_is_turned_off(): void
    {
        $product = $this->product(['quantity' => 0]);
        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]));
        $this->company->update(['track_stock' => false]);

        $this->purchaseService->cancelInvoice($invoice);

        $this->assertSame(0, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function cancelling_an_invoice_confirmed_without_tracking_does_not_change_the_stock(): void
    {
        $this->company->update(['track_stock' => false]);
        $product = $this->product(['quantity' => 5]);
        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]));
        $this->company->update(['track_stock' => true]);

        $this->purchaseService->cancelInvoice($invoice);

        $this->assertSame(5, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function the_stock_never_goes_below_zero(): void
    {
        $product = $this->product(['quantity' => 0]);
        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]));
        $product->update(['quantity' => 1]);

        $this->purchaseService->cancelInvoice($invoice);

        $this->assertSame(0, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function an_order_with_a_confirmed_invoice_cannot_be_cancelled(): void
    {
        $purchase = $this->saveOrder();
        $this->confirm($this->saveInvoice($purchase, '1'));

        $this->expectValidationErrorOn('purchase', fn () => $this->purchaseService->cancelOrder($purchase));
    }

    #[Test]
    public function cancelling_an_order_cancels_its_drafts(): void
    {
        $purchase = $this->saveOrder();
        $draft = $this->saveInvoice($purchase, '1');

        $this->purchaseService->cancelOrder($purchase);

        $this->assertSame(Purchase::CANCELLED, $purchase->fresh()->status);
        $this->assertSame(PurchaseInvoice::CANCELLED, $draft->fresh()->status);
    }

    #[Test]
    public function a_draft_invoice_can_be_deleted_but_a_confirmed_one_cannot(): void
    {
        $purchase = $this->saveOrder();
        $draft = $this->saveInvoice($purchase, '1');
        $confirmed = $this->confirm($this->saveInvoice($purchase, '2'));

        $this->purchaseService->deleteInvoice($draft);

        $this->assertSoftDeleted($draft);
        $this->expectValidationErrorOn('invoice', fn () => $this->purchaseService->deleteInvoice($confirmed));
    }

    #[Test]
    public function the_supplier_cannot_change_once_an_invoice_is_confirmed(): void
    {
        $purchase = $this->saveOrder();
        $this->confirm($this->saveInvoice($purchase, '1'));
        $other = Supplier::factory()->create(['company_id' => $this->company->id]);

        $this->expectValidationErrorOn('supplier_id', fn () => $this->purchaseService->saveOrder($this->company, [
            'supplier_id' => $other->id,
            'branch_id' => $this->branch->id,
            'reference' => $purchase->reference,
        ], $purchase));
    }

    #[Test]
    public function changing_the_order_currency_refreshes_the_rate_of_its_drafts(): void
    {
        $this->company->currencyRates()->create(['currency' => 'USD', 'conversion_rate' => 1.1]);
        $purchase = $this->saveOrder(['currency' => 'USD']);
        $draft = $this->purchaseService->saveInvoice($purchase, [
            'supplier_invoice_number' => 'D-1',
            'issue_date' => today()->toDateString(),
            'exchange_rate' => '0.5',
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
        ]);

        $this->purchaseService->saveOrder($this->company, [
            'supplier_id' => $this->supplier->id,
            'reference' => $purchase->reference,
            'order_date' => today()->toDateString(),
            'currency' => 'EUR',
        ], $purchase);

        $this->assertSame(0, bccomp('1', (string) $draft->fresh()->exchange_rate, 6));
    }

    #[Test]
    public function an_order_cannot_move_to_a_supplier_that_already_has_one_of_its_invoice_numbers(): void
    {
        $other = Supplier::factory()->create(['company_id' => $this->company->id]);
        $this->saveInvoice($this->saveOrder(['supplier_id' => $other->id]), '123');
        $purchase = $this->saveOrder();
        $this->saveInvoice($purchase, '123');

        $this->expectValidationErrorOn('supplier_id', fn () => $this->purchaseService->saveOrder($this->company, [
            'supplier_id' => $other->id,
            'reference' => $purchase->reference,
            'order_date' => today()->toDateString(),
        ], $purchase));
        $this->assertSame($this->supplier->id, $purchase->fresh()->supplier_id);
    }

    #[Test]
    public function an_invoice_total_beyond_the_column_capacity_is_a_validation_error(): void
    {
        $purchase = $this->saveOrder();

        $this->expectValidationErrorOn('items', fn () => $this->saveInvoice($purchase, 'BIG', [
            ['description' => 'Line', 'quantity' => 1001, 'unit_cost' => '9999999999999'],
        ]));
        $this->assertSame(0, PurchaseInvoice::count());
    }

    #[Test]
    public function a_new_draft_reopens_a_paid_order(): void
    {
        $purchase = $this->saveOrder();
        $purchase->update(['status' => Purchase::PAID]);

        $this->saveInvoice($purchase, 'NEW');

        $this->assertSame(Purchase::OPEN, $purchase->fresh()->status);
    }

    #[Test]
    public function an_exchange_rate_that_rounds_to_zero_is_rejected(): void
    {
        $this->company->currencyRates()->create(['currency' => 'USD', 'conversion_rate' => 1.1]);
        $purchase = $this->saveOrder(['currency' => 'USD']);

        $this->expectValidationErrorOn('exchange_rate', fn () => $this->purchaseService->saveInvoice($purchase, [
            'supplier_invoice_number' => 'R-1',
            'issue_date' => today()->toDateString(),
            'exchange_rate' => '0.0000001',
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveOrder(array $data = []): Purchase
    {
        return $this->purchaseService->saveOrder($this->company, [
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
    private function saveInvoice(Purchase $purchase, string $number, ?array $items = null): PurchaseInvoice
    {
        return $this->purchaseService->saveInvoice($purchase, [
            'supplier_invoice_number' => $number,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'items' => $items ?? [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
        ]);
    }

    private function confirm(PurchaseInvoice $invoice): PurchaseInvoice
    {
        return $this->purchaseService->confirmInvoice($invoice)->fresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(['company_id' => $this->company->id, 'currency' => 'EUR', ...$attributes]);
    }

    private function expectValidationErrorOn(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail('A validation error on '.$field.' was expected');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
