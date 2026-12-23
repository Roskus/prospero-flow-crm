<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Purchase;

use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchasePaymentControllerTest extends TestCase
{
    private Supplier $supplier;

    private Purchase $first;

    private Purchase $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user->company->update(['currency' => 'EUR']);
        $this->supplier = Supplier::factory()->create(['company_id' => $this->user->company_id, 'name' => 'Acme']);
        $branchId = Branch::ofCompany($this->user->company_id)->where('is_main', true)->value('id');
        $this->first = Purchase::factory()->create(['company_id' => $this->user->company_id, 'branch_id' => $branchId, 'supplier_id' => $this->supplier->id, 'reference' => 'PO-0037']);
        $this->second = Purchase::factory()->create(['company_id' => $this->user->company_id, 'branch_id' => $branchId, 'supplier_id' => $this->supplier->id, 'reference' => 'PO-0041']);
    }

    #[Test]
    public function the_form_lists_every_open_invoice_of_the_supplier_and_preselects_the_order(): void
    {
        $goods = $this->invoice($this->first, '12.10', '23088791');
        $fee = $this->invoice($this->first, '9.08', '23088924');
        $other = $this->invoice($this->second, '30', '23090000');
        PurchaseInvoice::factory()->total(5)->create(['purchase_id' => $this->second->id, 'supplier_invoice_number' => 'DRAFT-1']);

        $response = $this->get(route('purchase.payment.create', ['supplier' => $this->supplier->id, 'purchase' => $this->first->id]));

        $response->assertOk();
        $response->assertSee('PO-0037');
        $response->assertSee('PO-0041');
        $response->assertSee('23090000');
        $response->assertDontSee('DRAFT-1');
        $response->assertSee('id="pay_'.$goods->id.'" class="form-check-input pay-invoice" checked', false);
        $response->assertSee('id="pay_'.$fee->id.'" class="form-check-input pay-invoice" checked', false);
        $response->assertDontSee('id="pay_'.$other->id.'" class="form-check-input pay-invoice" checked', false);
    }

    #[Test]
    public function one_payment_settles_invoices_of_two_orders(): void
    {
        $a = $this->invoice($this->first, '12.10');
        $b = $this->invoice($this->first, '9.08');
        $c = $this->invoice($this->second, '30');

        $response = $this->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [
                ['id' => $a->id, 'amount' => '12.10'],
                ['id' => $b->id, 'amount' => '9.08'],
                ['amount' => '30'],
                ['id' => $c->id, 'amount' => '30'],
            ],
            'payment_method' => Transaction::METHOD_CARD,
            'reference' => 'BANK-1',
        ]);

        $response->assertRedirect(route('purchase.show', $this->first->id));
        $payment = Transaction::query()->sole();
        $this->assertSame(0, bccomp('51.18', (string) $payment->amount, 2));
        $this->assertSame(Purchase::PAID, $this->first->fresh()->status);
        $this->assertSame(Purchase::PAID, $this->second->fresh()->status);
    }

    #[Test]
    public function no_invoice_chosen_is_refused(): void
    {
        $this->invoice($this->first, '10');

        $this->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [['amount' => '10']],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertSessionHasErrors('invoices');
    }

    #[Test]
    public function an_amount_above_the_balance_is_refused(): void
    {
        $invoice = $this->invoice($this->first, '10');

        $this->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [['id' => $invoice->id, 'amount' => '11']],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertSessionHasErrors('invoices.0.amount');

        $this->assertSame(0, Transaction::count());
    }

    #[Test]
    public function a_supplier_of_another_company_is_not_found(): void
    {
        $foreign = Supplier::factory()->create();

        $this->get(route('purchase.payment.create', $foreign->id))->assertNotFound();
    }

    #[Test]
    public function deleting_the_payment_from_the_invoice_page_reopens_both_orders(): void
    {
        $a = $this->invoice($this->first, '10');
        $b = $this->invoice($this->second, '20');
        $this->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [['id' => $a->id, 'amount' => '10'], ['id' => $b->id, 'amount' => '20']],
            'payment_method' => Transaction::METHOD_CARD,
        ]);
        $payment = Transaction::query()->sole();

        $this->get(route('purchase.invoice.show', $a->id))->assertOk()->assertSee(route('purchase.payment.delete', ['id' => $payment->id, 'invoice' => $a->id]), false);
        $this->delete(route('purchase.payment.delete', ['id' => $payment->id, 'invoice' => $a->id]))->assertRedirect(route('purchase.invoice.show', $a->id));

        $this->assertSame(PurchaseInvoice::CONFIRMED, $a->fresh()->status);
        $this->assertSame(PurchaseInvoice::CONFIRMED, $b->fresh()->status);
        $this->assertSame(Purchase::OPEN, $this->second->fresh()->status);
    }

    #[Test]
    public function a_user_without_pay_purchase_does_not_see_the_action_and_cannot_pay(): void
    {
        $invoice = $this->invoice($this->first, '10');
        $user = User::factory()->create(['company_id' => $this->user->company_id]);
        $user->givePermissionTo(Permission::findOrCreate('read purchase', 'web'));

        $this->actingAs($user)->get(route('purchase.invoice.show', $invoice->id))->assertOk()->assertDontSee(route('purchase.payment.create', ['supplier' => $this->supplier->id, 'invoice' => $invoice->id]), false);
        $this->actingAs($user)->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [['id' => $invoice->id, 'amount' => '10']],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertForbidden();
    }

    #[Test]
    public function a_deleted_supplier_can_still_be_paid(): void
    {
        $invoice = $this->invoice($this->first, '10');
        $this->supplier->delete();

        $this->get(route('purchase.payment.create', $this->supplier->id))->assertOk()->assertSee($invoice->supplier_invoice_number);
        $this->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [['id' => $invoice->id, 'amount' => '10']],
            'payment_method' => Transaction::METHOD_CARD,
        ])->assertSessionHasNoErrors();

        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function a_failed_payment_keeps_the_amount_typed_in_each_row(): void
    {
        $this->invoice($this->first, '50');
        $second = $this->invoice($this->second, '100');

        $this->post(route('purchase.payment.save', $this->supplier->id), [
            'invoices' => [1 => ['id' => $second->id, 'amount' => '25']],
            'payment_method' => Transaction::METHOD_TRANSFER,
        ])->assertSessionHasErrors('bank_account_id');

        $this->assertSame('25', session()->getOldInput('invoices.1.amount'));
    }

    #[Test]
    public function the_form_restores_each_amount_to_its_invoice_when_the_list_changes(): void
    {
        $first = $this->invoice($this->first, '50');
        $second = $this->invoice($this->second, '100');
        $first->update(['status' => PurchaseInvoice::PAID, 'paid_amount' => '50']);

        $response = $this->withSession(['_old_input' => ['invoices' => [
            $first->id => ['id' => $first->id, 'amount' => '50'],
            $second->id => ['id' => $second->id, 'amount' => '25'],
        ]]])->get(route('purchase.payment.create', $this->supplier->id));

        $response->assertOk()
            ->assertSee('name="invoices['.$second->id.'][amount]"', false)
            ->assertSee('value="25"', false)
            ->assertDontSee('name="invoices['.$first->id.'][amount]"', false);
    }

    private function invoice(Purchase $purchase, string $total, ?string $number = null): PurchaseInvoice
    {
        return PurchaseInvoice::factory()->total($total)->confirmed()->create([
            'purchase_id' => $purchase->id,
            ...($number !== null ? ['supplier_invoice_number' => $number] : []),
        ]);
    }
}
