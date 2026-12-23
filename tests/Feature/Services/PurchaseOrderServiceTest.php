<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

class PurchaseOrderServiceTest extends PurchaseServiceTestCase
{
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
        $this->orderService->cancelOrder($cancelled);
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
    public function an_order_with_a_confirmed_invoice_cannot_be_cancelled(): void
    {
        $purchase = $this->saveOrder();
        $this->confirm($this->saveInvoice($purchase, '1'));

        $this->expectValidationErrorOn('purchase', fn () => $this->orderService->cancelOrder($purchase));
    }

    #[Test]
    public function cancelling_an_order_cancels_its_drafts(): void
    {
        $purchase = $this->saveOrder();
        $draft = $this->saveInvoice($purchase, '1');

        $this->orderService->cancelOrder($purchase);

        $this->assertSame(Purchase::CANCELLED, $purchase->fresh()->status);
        $this->assertSame(PurchaseInvoice::CANCELLED, $draft->fresh()->status);
    }

    #[Test]
    public function the_supplier_cannot_change_once_an_invoice_is_confirmed(): void
    {
        $purchase = $this->saveOrder();
        $this->confirm($this->saveInvoice($purchase, '1'));
        $other = Supplier::factory()->create(['company_id' => $this->company->id]);

        $this->expectValidationErrorOn('supplier_id', fn () => $this->orderService->saveOrder($this->company, [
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
        $draft = $this->invoiceService->saveInvoice($purchase, [
            'supplier_invoice_number' => 'D-1',
            'issue_date' => today()->toDateString(),
            'exchange_rate' => '0.5',
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
        ]);

        $this->orderService->saveOrder($this->company, [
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

        $this->expectValidationErrorOn('supplier_id', fn () => $this->orderService->saveOrder($this->company, [
            'supplier_id' => $other->id,
            'reference' => $purchase->reference,
            'order_date' => today()->toDateString(),
        ], $purchase));
        $this->assertSame($this->supplier->id, $purchase->fresh()->supplier_id);
    }

    #[Test]
    public function a_reference_of_zero_is_kept(): void
    {
        $this->assertSame('0', $this->saveOrder(['reference' => '0'])->reference);
    }

    #[Test]
    public function the_order_status_is_read_once_the_change_is_committed(): void
    {
        $purchase = $this->saveOrder();
        $invoice = PurchaseInvoice::factory()->total(10)->confirmed()->create(['purchase_id' => $purchase->id]);

        DB::transaction(function () use ($purchase, $invoice): void {
            $invoice->update(['status' => PurchaseInvoice::PAID, 'paid_amount' => '10']);
            $this->orderService->refreshOrderStatus($purchase);

            $this->assertSame(Purchase::OPEN, $purchase->fresh()->status);
        });

        $this->assertSame(Purchase::PAID, $purchase->fresh()->status);
    }
}
