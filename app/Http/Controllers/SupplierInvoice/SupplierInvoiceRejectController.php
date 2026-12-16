<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Enums\SupplierInvoiceStatus;
use App\Http\Controllers\MainController;
use App\Models\SupplierInvoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * A rejected invoice is kept so the same file is still detected as already uploaded.
 */
class SupplierInvoiceRejectController extends MainController
{
    public function reject(int $id): RedirectResponse
    {
        $invoice = SupplierInvoice::where('company_id', Auth::user()->company_id)->findOrFail($id);
        abort_unless($invoice->status->isOpen(), 404);
        $invoice->update(['status' => SupplierInvoiceStatus::Rejected, 'validated_by' => Auth::id(), 'validated_at' => now()]);

        return redirect('/supplier/purchase')->with('success', __('Invoice rejected'));
    }
}
