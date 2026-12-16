<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Http\Controllers\MainController;
use App\Models\SupplierInvoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierInvoiceFileController extends MainController
{
    public function show(int $id): StreamedResponse
    {
        $invoice = SupplierInvoice::where('company_id', Auth::user()->company_id)->findOrFail($id);

        return Storage::disk(SupplierInvoice::DISK)->response($invoice->file, $invoice->original_name);
    }
}
