<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\SupplierInvoice;

use App\Enums\SupplierInvoiceStatus;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SupplierInvoiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(SupplierInvoice::DISK);
        Storage::fake('public');
        $this->user->company->update(['vat' => 'B87654325', 'currency' => 'EUR']);
        Process::fake([
            'pdftotext *' => Process::result(file_get_contents(base_path('tests/Fixtures/supplier_invoice/layout.txt'))),
            'zbarimg *' => Process::result(exitCode: 4),
            '*' => Process::result(),
        ]);
    }

    private function upload(string $content = 'pdf-1'): void
    {
        $this->post('/supplier/purchase/upload', ['files' => [UploadedFile::fake()->createWithContent('factura.pdf', $content)]]);
    }

    #[Test]
    public function the_same_file_is_only_uploaded_once(): void
    {
        $this->upload();
        $this->upload();

        $this->assertSame(1, SupplierInvoice::count());
        $this->assertSame(SupplierInvoiceStatus::Uploaded, SupplierInvoice::first()->status);
    }

    #[Test]
    public function the_cron_leaves_the_invoice_pending_with_the_supplier_matched_by_nif(): void
    {
        $supplier = Supplier::factory()->create(['company_id' => $this->user->company_id, 'vat' => 'ES-B12345674']);
        $this->upload();

        $this->artisan('crm:supplier-invoice:process')->assertSuccessful();

        $invoice = SupplierInvoice::first();
        $this->assertSame(SupplierInvoiceStatus::Pending, $invoice->status);
        $this->assertSame($supplier->id, $invoice->supplier_id);
        $this->assertSame('F2026-0815', $invoice->invoice_number);
        $this->assertSame('2026-12-03', $invoice->issue_date->format('Y-m-d'));
        $this->assertSame('726.00', $invoice->total);
        $this->assertCount(3, $invoice->items);
    }

    #[Test]
    public function the_same_invoice_in_another_file_is_marked_as_duplicate(): void
    {
        $this->upload('pdf-1');
        $this->upload('pdf-2');

        $this->artisan('crm:supplier-invoice:process');

        $invoices = SupplierInvoice::orderBy('id')->get();
        $this->assertSame(SupplierInvoiceStatus::Pending, $invoices[0]->status);
        $this->assertSame(SupplierInvoiceStatus::Duplicate, $invoices[1]->status);
        $this->assertSame($invoices[0]->id, $invoices[1]->duplicate_of_id);
    }

    #[Test]
    public function validating_creates_the_new_supplier_and_a_pending_expense(): void
    {
        $this->upload();
        $this->artisan('crm:supplier-invoice:process');
        $invoice = SupplierInvoice::first();

        $this->post('/supplier/purchase/validate', [
            'id' => $invoice->id,
            'supplier_id' => '',
            'create_supplier' => '1',
            'supplier_name' => 'Suministros Garraf S.L.',
            'supplier_vat' => 'B12345674',
            'invoice_number' => 'F2026-0815',
            'issue_date' => '2026-12-03',
            'total' => '726.00',
            'currency' => 'EUR',
            'items' => [['description' => 'Papel A4', 'amount' => '726']],
        ])->assertRedirect('/supplier/purchase');

        $supplier = Supplier::where('vat', 'B12345674')->firstOrFail();
        $transaction = Transaction::firstOrFail();
        $this->assertSame([Transaction::EXPENSE, Transaction::PENDING, $supplier->id, 'F2026-0815'], [$transaction->type, $transaction->status, $transaction->supplier_id, $transaction->reference]);
        $this->assertEquals(726, $transaction->amount);
        Storage::disk('public')->assertExists($transaction->attachment);
        $this->assertSame(SupplierInvoiceStatus::Validated, $invoice->fresh()->status);
        $this->assertSame($transaction->id, $invoice->fresh()->transaction_id);
    }

    #[Test]
    public function a_rejected_invoice_creates_no_expense(): void
    {
        $this->upload();
        $this->artisan('crm:supplier-invoice:process');
        $invoice = SupplierInvoice::first();

        $this->post('/supplier/purchase/reject/'.$invoice->id)->assertRedirect('/supplier/purchase');

        $this->assertSame(SupplierInvoiceStatus::Rejected, $invoice->fresh()->status);
        $this->assertSame(0, Transaction::count());
    }

    #[Test]
    public function invoices_of_another_company_are_not_reachable(): void
    {
        $invoice = SupplierInvoice::create([
            'company_id' => \App\Models\Company::factory()->create()->id,
            'file' => 'x.pdf', 'original_name' => 'x.pdf', 'file_hash' => str_repeat('a', 64), 'status' => SupplierInvoiceStatus::Pending,
        ]);

        $this->get('/supplier/purchase/update/'.$invoice->id)->assertNotFound();
        $this->get('/supplier/purchase/file/'.$invoice->id)->assertNotFound();
    }
}
