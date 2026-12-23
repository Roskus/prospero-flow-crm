<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Purchase;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchaseInvoiceControllerTest extends TestCase
{
    private Purchase $purchase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user->company->update(['currency' => 'EUR']);
        $this->purchase = Purchase::factory()->create([
            'company_id' => $this->user->company_id,
            'branch_id' => Branch::ofCompany($this->user->company_id)->where('is_main', true)->value('id'),
            'supplier_id' => Supplier::factory()->create(['company_id' => $this->user->company_id])->id,
            'reference' => 'PO-0037',
        ]);
    }

    #[Test]
    public function the_invoice_form_is_shown_for_an_open_order(): void
    {
        $response = $this->get(route('purchase.invoice.create', $this->purchase->id));

        $response->assertOk();
        $response->assertSee('name="supplier_invoice_number"', false);
        $response->assertSee('name="items[0][description]"', false);
        $response->assertSee(str_replace('/', '\\/', route('purchase.product.search')), false);
    }

    #[Test]
    public function an_invoice_is_saved_as_draft_with_product_and_free_text_lines(): void
    {
        $product = Product::factory()->create(['company_id' => $this->user->company_id, 'quantity' => 0]);

        $response = $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'items' => [
                ['product_id' => $product->id, 'description' => 'Book', 'quantity' => 1, 'unit_cost' => 22, 'discount' => 45, 'tax' => 0],
                ['product_id' => '', 'description' => 'Dropship service fees', 'quantity' => 1, 'unit_cost' => '9.08', 'discount' => 0, 'tax' => 0],
                ['product_id' => '', 'description' => '', 'quantity' => 1, 'unit_cost' => '', 'discount' => 0, 'tax' => 0],
            ],
        ]));

        $invoice = PurchaseInvoice::query()->sole();
        $response->assertRedirect(route('purchase.invoice.show', $invoice->id));
        $this->assertSame(PurchaseInvoice::DRAFT, $invoice->status);
        $this->assertSame(2, $invoice->items()->count());
        $this->assertSame('21.18', $invoice->total);
        $this->assertSame(0, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function save_and_confirm_adds_the_stock(): void
    {
        $product = Product::factory()->create(['company_id' => $this->user->company_id, 'quantity' => 3, 'currency' => 'EUR']);

        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'confirm' => '1',
            'items' => [['product_id' => $product->id, 'description' => '', 'quantity' => 10, 'unit_cost' => 5]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(PurchaseInvoice::CONFIRMED, PurchaseInvoice::query()->sole()->status);
        $this->assertSame(13, (int) $product->fresh()->quantity);
    }

    #[Test]
    public function a_line_without_product_or_description_is_refused(): void
    {
        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'items' => [['product_id' => '', 'description' => '', 'quantity' => 1, 'unit_cost' => '5']],
        ]))->assertSessionHasErrors('items.0.description');
    }

    #[Test]
    public function a_product_of_another_company_is_refused(): void
    {
        $foreign = Product::factory()->create(['company_id' => Company::factory()->create()->id]);

        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'items' => [['product_id' => $foreign->id, 'description' => 'X', 'quantity' => 1, 'unit_cost' => '5']],
        ]))->assertSessionHasErrors('items.0.product_id');
    }

    #[Test]
    public function the_due_date_cannot_be_earlier_than_the_issue_date(): void
    {
        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'issue_date' => '2026-12-10',
            'due_date' => '2026-12-01',
        ]))->assertSessionHasErrors('due_date');
    }

    #[Test]
    public function a_duplicate_number_of_the_supplier_is_refused(): void
    {
        PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $this->purchase->id, 'supplier_invoice_number' => '23088791']);

        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData())->assertSessionHasErrors('supplier_invoice_number');
    }

    #[Test]
    public function the_attachment_is_stored_privately_and_served_only_to_its_company(): void
    {
        Storage::fake('local');

        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'attachment' => UploadedFile::fake()->create('23088791.pdf', 30, 'application/pdf'),
        ]))->assertSessionHasNoErrors();

        $invoice = PurchaseInvoice::query()->sole();
        Storage::disk('local')->assertExists($invoice->attachment);
        $this->assertStringStartsWith('purchases/'.$this->user->company_id.'/', $invoice->attachment);

        $this->get(route('purchase.invoice.attachment', $invoice->id))->assertOk();

        $stranger = User::factory()->create(['company_id' => Company::factory()->create()->id]);
        $stranger->assignRole('SuperAdmin');
        $this->actingAs($stranger)->get(route('purchase.invoice.attachment', $invoice->id))->assertNotFound();
    }

    #[Test]
    public function an_attachment_over_five_megabytes_is_rejected(): void
    {
        Storage::fake('local');

        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData([
            'attachment' => UploadedFile::fake()->create('scan.pdf', 5121, 'application/pdf'),
        ]))->assertSessionHasErrors('attachment');

        $this->assertSame(0, PurchaseInvoice::count());
    }

    #[Test]
    public function a_confirmed_invoice_cannot_be_edited(): void
    {
        $invoice = PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $this->purchase->id]);

        $this->get(route('purchase.invoice.edit', $invoice->id))->assertStatus(409);
        $this->post(route('purchase.invoice.update', $invoice->id), $this->invoiceData(['supplier_invoice_number' => 'X']))->assertSessionHasErrors('invoice');
        $this->get(route('purchase.invoice.show', $invoice->id))->assertDontSee(route('purchase.invoice.edit', $invoice->id), false);
    }

    #[Test]
    public function a_draft_is_updated_and_confirmed(): void
    {
        $invoice = PurchaseInvoice::factory()->create(['purchase_id' => $this->purchase->id]);

        $this->post(route('purchase.invoice.update', $invoice->id), $this->invoiceData(['supplier_invoice_number' => 'NEW-1']))
            ->assertRedirect(route('purchase.invoice.show', $invoice->id));
        $this->post(route('purchase.invoice.confirm', $invoice->id))->assertRedirect(route('purchase.invoice.show', $invoice->id));

        $invoice->refresh();
        $this->assertSame('NEW-1', $invoice->supplier_invoice_number);
        $this->assertSame(PurchaseInvoice::CONFIRMED, $invoice->status);
    }

    #[Test]
    public function a_confirmed_invoice_is_cancelled_and_a_draft_deleted(): void
    {
        $confirmed = PurchaseInvoice::factory()->confirmed()->create(['purchase_id' => $this->purchase->id]);
        $draft = PurchaseInvoice::factory()->create(['purchase_id' => $this->purchase->id]);

        $this->post(route('purchase.invoice.cancel', $confirmed->id))->assertRedirect(route('purchase.invoice.show', $confirmed->id));
        $this->delete(route('purchase.invoice.delete', $draft->id))->assertRedirect(route('purchase.show', $this->purchase->id));

        $this->assertSame(PurchaseInvoice::CANCELLED, $confirmed->fresh()->status);
        $this->assertSoftDeleted($draft);
    }

    #[Test]
    public function an_invoice_of_another_company_is_not_found(): void
    {
        $foreign = PurchaseInvoice::factory()->create([
            'purchase_id' => Purchase::factory()->forCompany(Company::factory()->create())->create()->id,
        ]);

        $this->get(route('purchase.invoice.show', $foreign->id))->assertNotFound();
        $this->post(route('purchase.invoice.confirm', $foreign->id))->assertNotFound();
        $this->post(route('purchase.invoice.save', $foreign->purchase_id), $this->invoiceData())->assertNotFound();
    }

    #[Test]
    public function a_cancelled_order_cannot_receive_invoices(): void
    {
        $this->purchase->update(['status' => Purchase::CANCELLED]);

        $this->get(route('purchase.invoice.create', $this->purchase->id))->assertStatus(409);
        $this->post(route('purchase.invoice.save', $this->purchase->id), $this->invoiceData())->assertSessionHasErrors('purchase');
    }

    #[Test]
    public function the_product_search_returns_company_products_with_their_cost(): void
    {
        Product::factory()->create(['company_id' => $this->user->company_id, 'name' => 'How not to hurt', 'cost' => 12.1]);
        Product::factory()->create(['company_id' => Company::factory()->create()->id, 'name' => 'How to hide']);

        $response = $this->getJson(route('purchase.product.search', ['term' => 'How']));

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.value', 'How not to hurt');
    }

    #[Test]
    public function a_seller_cannot_confirm_an_invoice(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);
        $seller = User::factory()->create(['company_id' => $this->user->company_id]);
        $seller->assignRole('Seller');
        $invoice = PurchaseInvoice::factory()->create(['purchase_id' => $this->purchase->id]);

        $this->actingAs($seller)->post(route('purchase.invoice.confirm', $invoice->id))->assertForbidden();

        $this->assertSame(PurchaseInvoice::DRAFT, $invoice->fresh()->status);
    }

    #[Test]
    public function an_attachment_downloads_when_the_invoice_number_has_slashes(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('purchases/'.$this->user->company_id.'/file.pdf', '%PDF');
        $invoice = PurchaseInvoice::factory()->create([
            'purchase_id' => $this->purchase->id,
            'supplier_invoice_number' => 'INV/2026/123',
            'attachment' => 'purchases/'.$this->user->company_id.'/file.pdf',
        ]);

        $this->get(route('purchase.invoice.attachment', $invoice->id))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename=INV-2026-123.pdf');
    }

    #[Test]
    public function a_user_who_only_updates_purchases_can_search_products(): void
    {
        $editor = User::factory()->create(['company_id' => $this->user->company_id]);
        $editor->givePermissionTo(Permission::findOrCreate('update purchase', 'web'));

        $this->actingAs($editor)->getJson(route('purchase.product.search', ['term' => 'x']))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function invoiceData(array $data = []): array
    {
        return [
            'supplier_invoice_number' => '23088791',
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'items' => [['product_id' => '', 'description' => 'Book', 'quantity' => 1, 'unit_cost' => '12.10', 'discount' => 0, 'tax' => 0]],
            ...$data,
        ];
    }
}
