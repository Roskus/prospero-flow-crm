<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Purchase\Invoice as PurchaseInvoice;
use PHPUnit\Framework\Attributes\Test;

class PurchaseStockServiceTest extends PurchaseServiceTestCase
{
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

        $this->confirm($this->invoiceService->saveInvoice($this->saveOrder(['currency' => 'USD']), [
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

        $this->invoiceService->cancelInvoice($invoice);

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

        $this->invoiceService->cancelInvoice($invoice);

        $this->assertSame(0, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function cancelling_an_invoice_confirmed_without_tracking_does_not_change_the_stock(): void
    {
        $this->company->update(['track_stock' => false]);
        $product = $this->product(['quantity' => 5]);
        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]));
        $this->company->update(['track_stock' => true]);

        $this->invoiceService->cancelInvoice($invoice);

        $this->assertSame(5, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function the_stock_never_goes_below_zero(): void
    {
        $product = $this->product(['quantity' => 0]);
        $invoice = $this->confirm($this->saveInvoice($this->saveOrder(), '1', [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]));
        $product->update(['quantity' => 1]);

        $this->invoiceService->cancelInvoice($invoice);

        $this->assertSame(0, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function a_converted_cost_beyond_the_column_capacity_leaves_the_invoice_as_a_draft(): void
    {
        $this->company->update(['currency' => 'ARS']);
        $this->company->currencyRates()->create(['currency' => 'USD', 'conversion_rate' => 1200]);
        $product = $this->product(['quantity' => 3, 'cost' => 10, 'currency' => 'ARS']);
        $invoice = $this->invoiceService->saveInvoice($this->saveOrder(['currency' => 'USD']), [
            'supplier_invoice_number' => '1',
            'exchange_rate' => 1200,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => '9000000000000']],
        ]);

        $this->expectValidationErrorOn('invoice', fn () => $this->invoiceService->confirmInvoice($invoice));

        $this->assertTrue($invoice->fresh()->isDraft());
        $this->assertSame(3, (int) $product->fresh()->quantity);
        $this->assertEquals(10, (float) $product->fresh()->cost);
    }
}
