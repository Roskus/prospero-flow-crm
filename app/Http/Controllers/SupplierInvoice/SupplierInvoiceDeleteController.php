<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Enums\SupplierInvoiceStatus;
use App\Http\Controllers\MainController;
use App\Models\SupplierInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class SupplierInvoiceDeleteController extends MainController
{
    public function delete(int $id): RedirectResponse
    {
        $invoice = SupplierInvoice::where('company_id', Auth::user()->company_id)
            ->where('status', '!=', SupplierInvoiceStatus::Validated)
            ->findOrFail($id);
        Storage::disk(SupplierInvoice::DISK)->delete($invoice->file);
        $invoice->delete();

        return redirect('/supplier/purchase')->with('success', __('Invoice deleted'));
    }
}
