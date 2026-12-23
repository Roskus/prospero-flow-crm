<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\Test;

class PurchaseInvoiceServiceTest extends PurchaseServiceTestCase
{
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
        $this->invoiceService->cancelInvoice($this->saveInvoice($purchase, '123'));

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
        $this->expectValidationErrorOn('due_date', fn () => $this->invoiceService->saveInvoice($this->saveOrder(), [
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

        $this->expectValidationErrorOn('invoice', fn () => $this->invoiceService->saveInvoice($purchase, ['items' => [['description' => 'Other', 'quantity' => 1, 'unit_cost' => 1]]], $invoice));
    }

    #[Test]
    public function a_cancelled_order_cannot_receive_invoices(): void
    {
        $purchase = $this->saveOrder();
        $this->orderService->cancelOrder($purchase);

        $this->expectValidationErrorOn('purchase', fn () => $this->saveInvoice($purchase, '1'));
    }

    #[Test]
    public function a_draft_invoice_can_be_deleted_but_a_confirmed_one_cannot(): void
    {
        $purchase = $this->saveOrder();
        $draft = $this->saveInvoice($purchase, '1');
        $confirmed = $this->confirm($this->saveInvoice($purchase, '2'));

        $this->invoiceService->deleteInvoice($draft);

        $this->assertSoftDeleted($draft);
        $this->expectValidationErrorOn('invoice', fn () => $this->invoiceService->deleteInvoice($confirmed));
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

        $this->expectValidationErrorOn('exchange_rate', fn () => $this->invoiceService->saveInvoice($purchase, [
            'supplier_invoice_number' => 'R-1',
            'issue_date' => today()->toDateString(),
            'exchange_rate' => '0.0000001',
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
        ]));
    }

    #[Test]
    public function a_file_that_cannot_be_stored_keeps_the_current_file(): void
    {
        Storage::fake(PurchaseInvoiceService::ATTACHMENT_DISK);
        Storage::disk(PurchaseInvoiceService::ATTACHMENT_DISK)->put('purchases/current.pdf', 'pdf');
        $invoice = $this->saveInvoice($this->saveOrder(), 'F-1');
        $invoice->update(['attachment' => 'purchases/current.pdf']);
        $file = Mockery::mock(UploadedFile::class);
        $file->shouldReceive('store')->andReturn(false);

        $this->expectValidationErrorOn('attachment', fn () => $this->invoiceService->saveInvoice($invoice->purchase, [
            'supplier_invoice_number' => 'F-2',
            'issue_date' => today()->toDateString(),
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_cost' => 100]],
            'attachment' => $file,
        ], $invoice));

        $this->assertSame('F-1', $invoice->fresh()->supplier_invoice_number);
        $this->assertSame('purchases/current.pdf', $invoice->fresh()->attachment);
        Storage::disk(PurchaseInvoiceService::ATTACHMENT_DISK)->assertExists('purchases/current.pdf');
    }

    #[Test]
    public function a_line_description_of_zero_is_kept(): void
    {
        $invoice = $this->saveInvoice($this->saveOrder(), 'Z-1', [['description' => '0', 'quantity' => 1, 'unit_cost' => 5]]);

        $this->assertSame('0', $invoice->items->first()->description);
    }
}
