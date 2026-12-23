<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Api\Purchase;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PurchaseInvoiceService;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class PurchaseApiTest extends TestCase
{
    private Supplier $supplier;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->user, 'api');
        $this->user->company->update(['currency' => 'EUR']);
        $this->supplier = Supplier::factory()->create(['company_id' => $this->user->company_id]);
        $this->branchId = (int) Branch::ofCompany($this->user->company_id)->where('is_main', true)->value('id');
    }

    #[Test]
    public function an_order_and_its_invoice_are_created(): void
    {
        $order = $this->postJson('/api/purchase', [
            'supplier_id' => $this->supplier->id,
            'reference' => 'PO-0037',
            'order_date' => today()->toDateString(),
            'currency' => 'EUR',
            'estimated_shipping_amount' => 9.08,
        ]);

        $order->assertCreated()->assertJsonPath('purchase.reference', 'PO-0037')->assertJsonPath('purchase.status', Purchase::OPEN);

        $invoice = $this->postJson('/api/purchase/invoice', [
            'purchase_id' => $order->json('purchase.id'),
            'supplier_invoice_number' => '23088791',
            'issue_date' => today()->toDateString(),
            'confirm' => true,
            'items' => [['description' => 'Book', 'quantity' => 1, 'unit_cost' => 22, 'discount' => 45]],
        ]);

        $invoice->assertCreated()
            ->assertJsonPath('invoice.total', '12.10')
            ->assertJsonPath('invoice.amount_due', '12.10')
            ->assertJsonPath('invoice.status', PurchaseInvoice::CONFIRMED)
            ->assertJsonCount(1, 'invoice.items');
    }

    #[Test]
    public function the_list_is_scoped_to_the_company(): void
    {
        $this->order(['reference' => 'PO-MINE']);
        Purchase::factory()->forCompany(Company::factory()->create())->create(['reference' => 'PO-THEIRS']);

        $this->getJson('/api/purchase')->assertOk()->assertJsonPath('count', 1)->assertJsonPath('purchases.0.reference', 'PO-MINE');
    }

    #[Test]
    public function updating_a_confirmed_invoice_is_a_conflict(): void
    {
        $invoice = PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $this->order()->id, 'supplier_invoice_number' => 'A-1']);

        $this->putJson('/api/purchase/invoice/'.$invoice->id, [
            'supplier_invoice_number' => 'A-2',
            'issue_date' => today()->toDateString(),
            'items' => [['description' => 'Other', 'quantity' => 1, 'unit_cost' => 1]],
        ])->assertStatus(409);

        $this->assertSame('A-1', $invoice->fresh()->supplier_invoice_number);
    }

    #[Test]
    public function cancelling_an_order_with_a_confirmed_invoice_is_a_conflict(): void
    {
        $order = $this->order();
        PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $order->id]);

        $this->postJson('/api/purchase/'.$order->id.'/cancel')->assertStatus(409);
        $this->deleteJson('/api/purchase/'.$order->id)->assertStatus(409);
    }

    #[Test]
    public function an_invoice_for_an_order_of_another_company_is_not_found(): void
    {
        $foreignOrder = Purchase::factory()->forCompany(Company::factory()->create())->create();

        $this->postJson('/api/purchase/invoice', [
            'purchase_id' => $foreignOrder->id,
            'supplier_invoice_number' => 'X-1',
            'issue_date' => today()->toDateString(),
            'items' => [['description' => 'Book', 'quantity' => 1, 'unit_cost' => 10]],
        ])->assertNotFound();

        $this->assertSame(0, PurchaseInvoice::count());
    }

    #[Test]
    public function an_invoice_needs_its_purchase_order(): void
    {
        $this->postJson('/api/purchase/invoice', [
            'supplier_invoice_number' => 'X-1',
            'issue_date' => today()->toDateString(),
            'items' => [['description' => 'Book', 'quantity' => 1, 'unit_cost' => 10]],
        ])->assertUnprocessable()->assertJsonValidationErrors('purchase_id');
    }

    #[Test]
    public function a_field_error_stays_a_validation_error(): void
    {
        $this->postJson('/api/purchase', [
            'supplier_id' => $this->supplier->id,
            'order_date' => today()->toDateString(),
            'currency' => 'EUR',
        ])->assertUnprocessable()->assertJsonValidationErrors('reference');
    }

    #[Test]
    public function an_order_or_invoice_of_another_company_is_not_found(): void
    {
        $foreignOrder = Purchase::factory()->forCompany(Company::factory()->create())->create();
        $foreignInvoice = PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $foreignOrder->id]);

        $this->getJson('/api/purchase/'.$foreignOrder->id)->assertNotFound();
        $this->getJson('/api/purchase/invoice/'.$foreignInvoice->id)->assertNotFound();
        $this->postJson('/api/purchase/invoice/'.$foreignInvoice->id.'/confirm')->assertNotFound();
    }

    #[Test]
    public function one_payment_settles_invoices_of_two_orders(): void
    {
        $a = PurchaseInvoice::factory()->total('12.10')->confirmed()->create(['purchase_id' => $this->order()->id]);
        $b = PurchaseInvoice::factory()->total('9.08')->confirmed()->create(['purchase_id' => $this->order()->id]);

        $response = $this->postJson('/api/purchase/payment', [
            'supplier_id' => $this->supplier->id,
            'invoices' => [['id' => $a->id, 'amount' => 12.10], ['id' => $b->id, 'amount' => 9.08]],
            'payment_method' => Transaction::METHOD_CARD,
        ]);

        $response->assertCreated()->assertJsonCount(2, 'payment.purchase_invoices');
        $this->assertSame(0, bccomp('21.18', (string) Transaction::query()->sole()->amount, 2));
        $this->getJson('/api/purchase/invoice/'.$a->id)->assertJsonPath('invoice.status', PurchaseInvoice::PAID)->assertJsonPath('invoice.amount_due', '0.00');
    }

    #[Test]
    public function paying_an_invoice_of_another_company_is_not_found(): void
    {
        $foreign = PurchaseInvoice::factory()->total(10)->confirmed()->create([
            'purchase_id' => Purchase::factory()->forCompany(Company::factory()->create())->create()->id,
        ]);

        $this->postJson('/api/purchase/payment', [
            'supplier_id' => $this->supplier->id,
            'invoices' => [['id' => $foreign->id, 'amount' => 10]],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertNotFound();

        $this->assertSame(0, Transaction::count());
    }

    #[Test]
    public function the_amount_of_a_supplier_payment_cannot_be_edited_through_the_transaction_api(): void
    {
        $invoice = PurchaseInvoice::factory()->total(10)->confirmed()->create(['purchase_id' => $this->order()->id]);
        $this->postJson('/api/purchase/payment', [
            'supplier_id' => $this->supplier->id,
            'invoices' => [['id' => $invoice->id, 'amount' => 10]],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertCreated();
        $payment = Transaction::query()->sole();

        $response = $this->putJson('/api/transaction/'.$payment->id, [
            'issue_date' => $payment->issue_date->toDateString(),
            'name' => $payment->name,
            'type' => Transaction::EXPENSE,
            'amount' => 5,
        ]);

        $response->assertUnprocessable();
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
        $this->assertSame(0, bccomp('10', (string) $payment->fresh()->amount, 2));
    }

    #[Test]
    public function a_supplier_payment_status_change_rolls_back_when_its_invoices_cannot_be_refreshed(): void
    {
        [$invoice, $payment] = $this->paidInvoice();
        $this->failInvoiceRefresh();

        $this->putJson('/api/transaction/'.$payment->id, [
            'issue_date' => $payment->issue_date->toDateString(),
            'name' => $payment->name,
            'type' => Transaction::EXPENSE,
            'amount' => 10,
            'status' => Transaction::PENDING,
        ])->assertServerError();

        $this->assertSame(Transaction::PAID, $payment->fresh()->status);
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function a_supplier_payment_deletion_rolls_back_when_its_invoices_cannot_be_refreshed(): void
    {
        [$invoice, $payment] = $this->paidInvoice();
        $this->failInvoiceRefresh();

        $this->deleteJson('/api/transaction/'.$payment->id)->assertServerError();

        $this->assertNotSoftDeleted($payment);
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function a_supplier_payment_deleted_from_the_accounting_screen_rolls_back_when_its_invoices_cannot_be_refreshed(): void
    {
        [$invoice, $payment] = $this->paidInvoice();
        $this->failInvoiceRefresh();

        $this->actingAs($this->user)->delete('/transaction/delete/'.$payment->id)->assertServerError();

        $this->assertNotSoftDeleted($payment);
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function an_amount_in_exponent_notation_is_a_validation_error(): void
    {
        $this->postJson('/api/purchase/invoice', [
            'purchase_id' => $this->order()->id,
            'supplier_invoice_number' => 'E-1',
            'issue_date' => today()->toDateString(),
            'items' => [['description' => 'Book', 'quantity' => '1e2', 'unit_cost' => 10]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
    }

    #[Test]
    public function paying_a_draft_invoice_is_a_conflict(): void
    {
        $draft = PurchaseInvoice::factory()->total(10)->create(['purchase_id' => $this->order()->id]);

        $this->postJson('/api/purchase/payment', [
            'supplier_id' => $this->supplier->id,
            'invoices' => [['id' => $draft->id, 'amount' => 1]],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertStatus(409);
    }

    #[Test]
    public function a_user_without_purchase_permissions_is_forbidden(): void
    {
        $user = User::factory()->create(['company_id' => $this->user->company_id]);

        $this->actingAs($user, 'api')->getJson('/api/purchase')->assertForbidden();
    }

    /**
     * @return array{PurchaseInvoice, Transaction}
     */
    private function paidInvoice(): array
    {
        $invoice = PurchaseInvoice::factory()->total(10)->confirmed()->create(['purchase_id' => $this->order()->id]);
        $this->postJson('/api/purchase/payment', [
            'supplier_id' => $this->supplier->id,
            'invoices' => [['id' => $invoice->id, 'amount' => 10]],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertCreated();
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);

        return [$invoice, Transaction::query()->sole()];
    }

    private function failInvoiceRefresh(): void
    {
        $this->mock(PurchaseInvoiceService::class)
            ->shouldReceive('refreshPaymentStatus')
            ->andThrow(new RuntimeException('Lock wait timeout exceeded'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes = []): Purchase
    {
        return Purchase::factory()->create([
            'company_id' => $this->user->company_id,
            'branch_id' => $this->branchId,
            'supplier_id' => $this->supplier->id,
            ...$attributes,
        ]);
    }
}
