<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Supplier invoices are kept on the private disk and only served to users of the company that owns them.
 */
class PurchaseInvoiceAttachmentController extends MainController
{
    public function download(Request $request, int $id): StreamedResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany($request->user()->company_id)->findOrFail($id);
        $disk = Storage::disk(PurchaseInvoiceService::ATTACHMENT_DISK);

        abort_if($invoice->attachment === null || ! $disk->exists($invoice->attachment), 404);

        $fileName = str_replace(['/', '\\'], '-', $invoice->supplier_invoice_number).'.'.pathinfo($invoice->attachment, PATHINFO_EXTENSION);

        return $disk->response($invoice->attachment, $fileName);
    }
}
