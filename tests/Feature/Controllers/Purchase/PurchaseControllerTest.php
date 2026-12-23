<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Purchase;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PurchaseControllerTest extends TestCase
{
    private Branch $branch;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user->company->update(['currency' => 'EUR']);
        $this->branch = Branch::ofCompany($this->user->company_id)->where('is_main', true)->firstOrFail();
        $this->supplier = Supplier::factory()->create(['company_id' => $this->user->company_id, 'name' => 'Acme']);
    }

    #[Test]
    public function the_create_form_prefills_today_and_the_company_currency(): void
    {
        $response = $this->get(route('purchase.create', ['supplier_id' => $this->supplier->id]));

        $response->assertOk();
        $response->assertSee('name="order_date"', false);
        $response->assertSee('value="'.today()->toDateString().'"', false);
        $response->assertSee('name="estimated_shipping_amount"', false);
    }

    #[Test]
    public function an_order_is_saved_with_its_estimates(): void
    {
        $response = $this->post(route('purchase.save'), $this->orderData(['estimated_goods_amount' => '12.10', 'estimated_shipping_amount' => '9.08']));

        $purchase = Purchase::query()->ofCompany($this->user->company_id)->sole();
        $response->assertRedirect(route('purchase.show', $purchase->id));
        $this->assertSame('PO-0037', $purchase->reference);
        $this->assertSame('21.18', $purchase->estimatedTotal());
        $this->assertSame($this->branch->id, $purchase->branch_id);
    }

    #[Test]
    public function the_order_date_is_required_and_not_in_the_future(): void
    {
        $this->post(route('purchase.save'), $this->orderData(['order_date' => '']))->assertSessionHasErrors('order_date');
        $this->post(route('purchase.save'), $this->orderData(['order_date' => today()->addDays(8)->toDateString()]))->assertSessionHasErrors('order_date');

        $this->assertSame(0, Purchase::count());
    }

    #[Test]
    public function a_negative_estimate_is_refused(): void
    {
        $this->post(route('purchase.save'), $this->orderData(['estimated_shipping_amount' => '-5']))->assertSessionHasErrors('estimated_shipping_amount');
    }

    #[Test]
    public function the_reference_follows_the_company_setting(): void
    {
        $this->post(route('purchase.save'), $this->orderData(['reference' => '']))->assertSessionHasErrors('reference');

        $this->user->company->update(['require_purchase_reference' => false]);

        $this->post(route('purchase.save'), $this->orderData(['reference' => '']))->assertSessionHasNoErrors();
        $this->assertSame(1, Purchase::count());
    }

    #[Test]
    public function a_duplicate_reference_for_the_supplier_is_refused(): void
    {
        $this->post(route('purchase.save'), $this->orderData());

        $this->post(route('purchase.save'), $this->orderData())->assertSessionHasErrors('reference');
    }

    #[Test]
    public function a_supplier_of_another_company_is_refused(): void
    {
        $foreign = Supplier::factory()->create(['company_id' => Company::factory()->create()->id]);

        $this->post(route('purchase.save'), $this->orderData(['supplier_id' => $foreign->id]))->assertSessionHasErrors('supplier_id');
    }

    #[Test]
    public function the_list_finds_an_order_by_reference_and_shows_its_invoiced_total(): void
    {
        $purchase = $this->createOrder(['reference' => 'PO-0037']);
        PurchaseInvoice::factory()->total('12.10')->confirmed()->create(['purchase_id' => $purchase->id, 'supplier_invoice_number' => '23088791']);
        PurchaseInvoice::factory()->total('9.08')->confirmed()->create(['purchase_id' => $purchase->id, 'supplier_invoice_number' => '23088924']);
        $this->createOrder(['reference' => 'PO-0099']);

        $response = $this->get(route('purchase.index', ['search' => 'PO-0037']));

        $response->assertOk();
        $response->assertSee('PO-0037');
        $response->assertDontSee('PO-0099');
        $response->assertSee('21.18');
        $response->assertSee('23088924');
    }

    #[Test]
    public function the_list_filters_overdue_orders(): void
    {
        $overdue = $this->createOrder(['reference' => 'PO-LATE']);
        PurchaseInvoice::factory()->total(10)->confirmed()->create(['purchase_id' => $overdue->id, 'due_date' => today()->subDay()->toDateString()]);
        $this->createOrder(['reference' => 'PO-ONTIME']);

        $response = $this->get(route('purchase.index', ['status' => 'overdue']));

        $response->assertSee('PO-LATE');
        $response->assertDontSee('PO-ONTIME');
    }

    #[Test]
    public function the_order_page_compares_the_estimate_with_the_invoiced_total(): void
    {
        $purchase = $this->createOrder(['estimated_goods_amount' => '12.10', 'estimated_shipping_amount' => '9.08']);
        PurchaseInvoice::factory()->total('12.10')->confirmed()->create(['purchase_id' => $purchase->id]);
        PurchaseInvoice::factory()->total('10.50')->confirmed()->create(['purchase_id' => $purchase->id]);

        $response = $this->get(route('purchase.show', $purchase->id));

        $response->assertOk();
        $response->assertSee('21.18');
        $response->assertSee('22.60');
        $response->assertSee('1.42');
    }

    #[Test]
    public function the_order_page_has_no_estimate_without_estimates(): void
    {
        $purchase = $this->createOrder();

        $this->get(route('purchase.show', $purchase->id))->assertOk()->assertDontSee('id="estimate"', false);
    }

    #[Test]
    public function an_order_of_another_company_is_not_found(): void
    {
        $foreign = Purchase::factory()->forCompany(Company::factory()->create())->create();

        $this->get(route('purchase.show', $foreign->id))->assertNotFound();
        $this->get(route('purchase.edit', $foreign->id))->assertNotFound();
        $this->post(route('purchase.cancel', $foreign->id))->assertNotFound();
        $this->delete(route('purchase.delete', $foreign->id))->assertNotFound();
    }

    #[Test]
    public function an_order_is_updated(): void
    {
        $purchase = $this->createOrder();

        $this->post(route('purchase.update', $purchase->id), $this->orderData(['reference' => 'PO-NEW', 'notes' => 'Changed']))
            ->assertRedirect(route('purchase.show', $purchase->id));

        $this->assertSame('PO-NEW', $purchase->fresh()->reference);
        $this->assertSame('Changed', $purchase->fresh()->notes);
    }

    #[Test]
    public function an_order_with_a_confirmed_invoice_cannot_be_cancelled(): void
    {
        $purchase = $this->createOrder();
        PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $purchase->id]);

        $this->post(route('purchase.cancel', $purchase->id))->assertSessionHasErrors('purchase');

        $this->assertSame(Purchase::OPEN, $purchase->fresh()->status);
    }

    #[Test]
    public function an_order_with_only_drafts_is_cancelled_or_deleted(): void
    {
        $cancelled = $this->createOrder();
        $deleted = $this->createOrder();

        $this->post(route('purchase.cancel', $cancelled->id))->assertRedirect(route('purchase.show', $cancelled->id));
        $this->delete(route('purchase.delete', $deleted->id))->assertRedirect(route('purchase.index'));

        $this->assertSame(Purchase::CANCELLED, $cancelled->fresh()->status);
        $this->assertSoftDeleted($deleted);
    }

    #[Test]
    public function the_supplier_page_lists_its_orders(): void
    {
        $this->createOrder(['reference' => 'PO-0037']);

        $response = $this->get('/supplier/update/'.$this->supplier->id);

        $response->assertOk();
        $response->assertSee('PO-0037');
        $response->assertSee(route('purchase.create', ['supplier_id' => $this->supplier->id]), false);
    }

    #[Test]
    public function a_seller_cannot_open_purchases_and_does_not_see_the_menu_entry(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);
        $seller = User::factory()->create(['company_id' => $this->user->company_id]);
        $seller->assignRole('Seller');

        $this->actingAs($seller)->get(route('purchase.index'))->assertForbidden();
        $this->actingAs($seller)->get('/')->assertDontSee(url('/purchase'), false);
    }

    #[Test]
    public function an_accountant_opens_purchases_and_sees_the_menu_entry(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);
        $accountant = User::factory()->create(['company_id' => $this->user->company_id]);
        $accountant->assignRole('Accountant');

        $this->actingAs($accountant)->get(route('purchase.index'))->assertOk()->assertSee(url('/purchase'), false);
    }

    #[Test]
    public function the_list_ignores_a_malformed_date_and_keeps_a_zero_search(): void
    {
        $this->createOrder(['reference' => 'PO-0']);
        $this->createOrder(['reference' => 'ABC']);

        $this->get(route('purchase.index', ['from' => 'not-a-date']))->assertOk();
        $this->get(route('purchase.index', ['search' => '0']))->assertOk()->assertSee('PO-0')->assertDontSee('ABC');
    }

    #[Test]
    public function the_edit_form_keeps_the_deleted_branch_and_the_currency_without_rate_of_the_order(): void
    {
        Branch::factory()->forCompany($this->user->company)->create(['code' => 'NEW', 'name' => 'Open']);
        $other = Branch::factory()->forCompany($this->user->company)->create(['code' => 'OLD', 'name' => 'Closed']);
        $order = $this->createOrder(['branch_id' => $other->id, 'currency' => 'GBP']);
        $other->delete();

        $this->get(route('purchase.edit', $order->id))
            ->assertOk()
            ->assertSee('<option value="'.$other->id.'" selected', false)
            ->assertSee('value="GBP"', false);
    }

    #[Test]
    public function an_order_keeps_its_deleted_supplier_and_branch_when_it_is_edited(): void
    {
        Branch::factory()->forCompany($this->user->company)->create(['code' => 'NEW', 'name' => 'Open']);
        $closed = Branch::factory()->forCompany($this->user->company)->create(['code' => 'OLD', 'name' => 'Closed']);
        $order = $this->createOrder(['branch_id' => $closed->id, 'currency' => 'EUR']);
        $closed->delete();
        $this->supplier->delete();

        $this->post(route('purchase.update', $order->id), $this->orderData(['branch_id' => $closed->id, 'notes' => 'Second delivery']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('purchase.show', $order->id));

        $order->refresh();
        $this->assertSame('Second delivery', $order->notes);
        $this->assertSame($closed->id, $order->branch_id);
        $this->assertSame($this->supplier->id, $order->supplier_id);
    }

    #[Test]
    public function an_order_cannot_move_to_a_deleted_supplier(): void
    {
        $order = $this->createOrder(['currency' => 'EUR']);
        $deleted = Supplier::factory()->create(['company_id' => $this->user->company_id]);
        $deleted->delete();

        $this->post(route('purchase.update', $order->id), $this->orderData(['supplier_id' => $deleted->id]))
            ->assertSessionHasErrors('supplier_id');

        $this->assertSame($this->supplier->id, $order->fresh()->supplier_id);
    }

    #[Test]
    public function a_cancelled_order_without_confirmed_invoices_can_still_be_deleted(): void
    {
        $order = $this->createOrder(['status' => Purchase::CANCELLED]);

        $this->get(route('purchase.show', $order->id))
            ->assertSee(route('purchase.delete', $order->id), false)
            ->assertDontSee(route('purchase.cancel', $order->id), false);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function orderData(array $data = []): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'reference' => 'PO-0037',
            'order_date' => today()->toDateString(),
            'currency' => 'EUR',
            ...$data,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createOrder(array $attributes = []): Purchase
    {
        return Purchase::factory()->create([
            'company_id' => $this->user->company_id,
            'branch_id' => $this->branch->id,
            'supplier_id' => $this->supplier->id,
            ...$attributes,
        ]);
    }
}
