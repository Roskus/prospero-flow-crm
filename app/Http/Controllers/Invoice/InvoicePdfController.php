<?php

declare(strict_types=1);

namespace App\Http\Controllers\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Bank\Account;
use App\Models\Invoice;
use App\Services\PdfRenderService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InvoicePdfController extends MainController
{
    public function download(Request $request, int $id, PdfRenderService $pdfRenderService): Response
    {
        $invoice = Invoice::query()
            ->ofCompany($request->user()->company_id)
            ->with(['items', 'order', 'company'])
            ->findOrFail($id);

        $html = view('invoice.pdf', [
            'invoice' => $invoice,
            'bankAccounts' => Account::shownOnInvoicesOf($invoice->company_id),
        ])->render();

        $pdf = $pdfRenderService->render($html);

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="invoice_'.$invoice->fullNumber().'.pdf"');
    }
}
