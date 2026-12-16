<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Http\Controllers\MainController;
use App\Http\Requests\SupplierInvoiceValidateRequest;
use App\Models\SupplierInvoice;
use App\Services\SupplierInvoice\SupplierInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class SupplierInvoiceValidateController extends MainController
{
    public function save(SupplierInvoiceValidateRequest $request, SupplierInvoiceService $service): RedirectResponse
    {
        $invoice = SupplierInvoice::where('company_id', Auth::user()->company_id)->findOrFail($request->id);
        abort_unless($invoice->status->isOpen(), 404);
        $data = $request->safe()->except(['id', 'items', 'create_supplier']);

        $service->validate($invoice, $data, $request->validated('items', []), $request->boolean('create_supplier'), (int) Auth::id());

        return redirect('/supplier/purchase')->with('success', __('Invoice validated, the expense was added to accounting'));
    }
}
