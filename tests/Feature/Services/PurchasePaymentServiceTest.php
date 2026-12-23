<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Bank\Account;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\Transaction\Category;
use App\Services\PurchaseInvoiceService;
use App\Services\PurchasePaymentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PurchasePaymentServiceTest extends TestCase
{
    private PurchasePaymentService $paymentService;

    private PurchaseInvoiceService $invoiceService;

    private Company $company;

    private Branch $branch;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymentService = app(PurchasePaymentService::class);
        $this->invoiceService = app(PurchaseInvoiceService::class);
        $this->company = Company::factory()->create(['currency' => 'EUR']);
        $this->branch = Branch::factory()->forCompany($this->company)->create(['name' => 'Centro']);
        $this->supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Acme']);
    }

    #[Test]
    public function one_payment_settles_the_goods_and_the_service_fee_of_an_order(): void
    {
        $purchase = $this->order();
        $goods = $this->invoice($purchase, '12.10', '23088791');
        $fee = $this->invoice($purchase, '9.08', '23088924');

        $payment = $this->pay([$goods->id => '12.10', $fee->id => '9.08']);

        $this->assertSame(1, Transaction::count());
        $this->assertSame(Transaction::EXPENSE, $payment->type);
        $this->assertSame(Transaction::PAID, $payment->status);
        $this->assertSame($this->supplier->id, $payment->supplier_id);
        $this->assertSame(0, bccomp('21.18', (string) $payment->amount, 2));
        $this->assertStringContainsString('23088791', $payment->name);
        $this->assertStringContainsString('23088924', $payment->name);
        $this->assertSame(PurchaseInvoice::PAID, $goods->fresh()->status);
        $this->assertSame(PurchaseInvoice::PAID, $fee->fresh()->status);
        $this->assertSame(Purchase::PAID, $purchase->fresh()->status);
    }

    #[Test]
    public function one_payment_settles_invoices_of_several_orders(): void
    {
        $first = $this->order();
        $second = $this->order();
        $a = $this->invoice($first, '10');
        $b = $this->invoice($second, '20');
        $c = $this->invoice($second, '5');

        $payment = $this->pay([$a->id => '10', $b->id => '20', $c->id => '5']);

        $this->assertSame(0, bccomp('35', (string) $payment->amount, 2));
        $this->assertSame(3, $payment->purchaseInvoices()->count());
        $this->assertSame(Purchase::PAID, $first->fresh()->status);
        $this->assertSame(Purchase::PAID, $second->fresh()->status);
    }

    #[Test]
    public function a_partial_payment_leaves_the_invoice_partially_paid_and_the_order_open(): void
    {
        $purchase = $this->order();
        $invoice = $this->invoice($purchase, '500');

        $this->pay([$invoice->id => '200']);

        $invoice->refresh();
        $this->assertSame(PurchaseInvoice::PARTIALLY_PAID, $invoice->status);
        $this->assertSame('300.00', $invoice->balance());
        $this->assertSame(Purchase::OPEN, $purchase->fresh()->status);
    }

    #[Test]
    public function a_payment_above_the_balance_is_refused(): void
    {
        $invoice = $this->invoice($this->order(), '500');
        $this->pay([$invoice->id => '300']);

        try {
            $this->pay([$invoice->id => '300']);
            $this->fail('The payment should be refused');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('200.00', $exception->errors()['invoices.0.amount'][0]);
        }

        $this->assertSame(1, Transaction::count());
    }

    #[Test]
    public function invoices_of_different_suppliers_cannot_share_a_payment(): void
    {
        $other = Supplier::factory()->create(['company_id' => $this->company->id]);
        $mine = $this->invoice($this->order(), '10');
        $theirs = $this->invoice($this->order(['supplier_id' => $other->id]), '10');

        $this->expectValidationErrorOn('invoices', fn () => $this->pay([$mine->id => '10', $theirs->id => '10']));
        $this->assertSame(0, Transaction::count());
    }

    #[Test]
    public function draft_and_cancelled_invoices_cannot_be_paid(): void
    {
        $purchase = $this->order();
        $draft = PurchaseInvoice::factory()->total(10)->create(['purchase_id' => $purchase->id]);
        $cancelled = PurchaseInvoice::factory()->total(10)->cancelled()->create(['purchase_id' => $purchase->id]);

        $this->expectValidationErrorOn('invoice', fn () => $this->pay([$draft->id => '10']));
        $this->expectValidationErrorOn('invoice', fn () => $this->pay([$cancelled->id => '10']));
    }

    #[Test]
    public function an_invoice_of_another_company_is_not_found(): void
    {
        $otherCompany = Company::factory()->create();
        $foreign = PurchaseInvoice::factory()->total(10)->confirmed()->create([
            'purchase_id' => Purchase::factory()->forCompany($otherCompany)->create()->id,
        ]);

        $this->expectException(ModelNotFoundException::class);

        $this->pay([$foreign->id => '10']);
    }

    #[Test]
    public function usd_invoices_paid_in_the_company_currency_are_converted(): void
    {
        $this->company->update(['currency' => 'ARS']);
        $this->company->currencyRates()->create(['currency' => 'USD', 'conversion_rate' => 1250]);
        $purchase = $this->order(['currency' => 'USD']);
        $a = $this->invoice($purchase, '30', null, ['exchange_rate' => 1200]);
        $b = $this->invoice($purchase, '20', null, ['exchange_rate' => 1200]);

        $payment = $this->pay([$a->id => '30', $b->id => '20'], ['currency' => 'ARS']);

        $this->assertSame('ARS', $payment->currency);
        $this->assertSame(0, bccomp('60000', (string) $payment->amount, 2));
        $this->assertSame(PurchaseInvoice::PAID, $a->fresh()->status);
    }

    #[Test]
    public function invoices_in_different_currencies_cannot_share_a_payment(): void
    {
        $this->company->currencyRates()->create(['currency' => 'USD', 'conversion_rate' => 1.1]);
        $eur = $this->invoice($this->order(), '10');
        $usd = $this->invoice($this->order(['currency' => 'USD']), '10');

        $this->expectValidationErrorOn('invoices', fn () => $this->pay([$eur->id => '10', $usd->id => '10']));
    }

    #[Test]
    public function a_transfer_needs_a_source_account(): void
    {
        $invoice = $this->invoice($this->order(), '10');

        $this->expectValidationErrorOn('bank_account_id', fn () => $this->pay([$invoice->id => '10'], ['payment_method' => Transaction::METHOD_TRANSFER]));
    }

    #[Test]
    public function a_cash_payment_comes_from_the_cash_account_of_the_order_branch(): void
    {
        $invoice = $this->invoice($this->order(), '10');

        $payment = $this->pay([$invoice->id => '10'], ['payment_method' => Transaction::METHOD_CASH]);

        $account = Account::query()->findOrFail($payment->bank_account_id);
        $this->assertSame($this->branch->id, $account->branch_id);
        $this->assertSame(Account::TYPE_CASH, $account->type);
    }

    #[Test]
    public function a_payment_is_categorized_as_purchases_by_default(): void
    {
        $invoice = $this->invoice($this->order(), '10');

        $payment = $this->pay([$invoice->id => '10']);

        $this->assertSame(Category::PURCHASES, $payment->category->name);
        $this->assertSame($this->company->id, $payment->category->company_id);
    }

    #[Test]
    public function deleting_a_shared_payment_restores_every_invoice_and_order(): void
    {
        $first = $this->order();
        $second = $this->order();
        $a = $this->invoice($first, '10');
        $b = $this->invoice($second, '20');
        $payment = $this->pay([$a->id => '10', $b->id => '20']);

        $payment->delete();

        $this->assertSame(PurchaseInvoice::CONFIRMED, $a->fresh()->status);
        $this->assertSame('0.00', (string) $b->fresh()->paid_amount);
        $this->assertSame(Purchase::OPEN, $first->fresh()->status);
        $this->assertSame(Purchase::OPEN, $second->fresh()->status);
    }

    #[Test]
    public function restoring_a_payment_settles_the_invoices_again(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $payment = $this->pay([$invoice->id => '10']);
        $payment->delete();

        $payment->restore();

        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function force_deleting_a_payment_restores_the_invoice(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $payment = $this->pay([$invoice->id => '10']);

        $payment->forceDelete();

        $this->assertSame(PurchaseInvoice::CONFIRMED, $invoice->fresh()->status);
    }

    #[Test]
    public function the_amount_of_a_supplier_payment_cannot_be_edited(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $payment = $this->pay([$invoice->id => '10']);

        $this->expectValidationErrorOn('amount', fn () => $payment->fresh()->update(['amount' => 5]));
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function the_reference_of_a_supplier_payment_can_be_edited(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $payment = $this->pay([$invoice->id => '10']);

        $payment->fresh()->update(['reference' => 'BANK-123', 'amount' => '10.00']);

        $this->assertSame('BANK-123', $payment->fresh()->reference);
        $this->assertSame(PurchaseInvoice::PAID, $invoice->fresh()->status);
    }

    #[Test]
    public function an_invoice_with_payments_cannot_be_cancelled(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $this->pay([$invoice->id => '4']);

        $this->expectValidationErrorOn('invoice', fn () => $this->invoiceService->cancelInvoice($invoice));
    }

    #[Test]
    public function an_open_invoice_past_its_due_date_is_overdue_until_paid(): void
    {
        $invoice = $this->invoice($this->order(), '100', null, ['due_date' => today()->subWeek()->toDateString()]);

        $this->assertTrue($invoice->fresh()->isOverdue());
        $this->assertSame(1, PurchaseInvoice::query()->overdue()->count());

        $this->pay([$invoice->id => '100']);

        $this->assertFalse($invoice->fresh()->isOverdue());
        $this->assertSame(0, PurchaseInvoice::query()->overdue()->count());
    }

    #[Test]
    public function a_payment_set_back_to_pending_reopens_its_invoices(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $payment = $this->pay([$invoice->id => '10']);

        $payment->update(['status' => Transaction::PENDING]);

        $this->assertSame(PurchaseInvoice::CONFIRMED, $invoice->fresh()->status);
        $this->assertSame(0, bccomp('0', (string) $invoice->fresh()->paid_amount, 2));
    }

    #[Test]
    public function a_supplier_payment_cannot_become_income(): void
    {
        $invoice = $this->invoice($this->order(), '10');
        $payment = $this->pay([$invoice->id => '10']);

        $this->expectValidationErrorOn('amount', fn () => $payment->update(['type' => Transaction::INCOME]));
        $this->assertSame(Transaction::EXPENSE, $payment->fresh()->type);
    }

    #[Test]
    public function an_amount_error_names_the_row_of_the_form(): void
    {
        $invoice = $this->invoice($this->order(), '10');

        $this->expectValidationErrorOn('invoices.3.amount', fn () => $this->paymentService->register($this->supplier, [
            'invoices' => [3 => ['id' => $invoice->id, 'amount' => '25']],
            'payment_method' => Transaction::METHOD_CARD,
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes = []): Purchase
    {
        return Purchase::factory()->create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'supplier_id' => $this->supplier->id,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function invoice(Purchase $purchase, string $total, ?string $number = null, array $attributes = []): PurchaseInvoice
    {
        return PurchaseInvoice::factory()->total($total)->confirmed()->create([
            'purchase_id' => $purchase->id,
            ...($number !== null ? ['supplier_invoice_number' => $number] : []),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<int, string>  $amounts  settled amount by invoice id
     * @param  array<string, mixed>  $data
     */
    private function pay(array $amounts, array $data = []): Transaction
    {
        return $this->paymentService->register($this->supplier, [
            'invoices' => collect($amounts)->map(fn (string $amount, int $id): array => ['id' => $id, 'amount' => $amount])->values()->all(),
            'payment_method' => Transaction::METHOD_CARD,
            ...$data,
        ]);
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
