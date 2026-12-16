<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Http\Controllers\MainController;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Transaction\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class SupplierInvoiceUpdateController extends MainController
{
    public function update(int $id): View
    {
        $companyId = (int) Auth::user()->company_id;
        $invoice = SupplierInvoice::where('company_id', $companyId)->with(['items', 'duplicateOf'])->findOrFail($id);
        abort_unless($invoice->status->isOpen(), 404);

        return view('supplier_invoice.supplier_invoice', [
            'invoice' => $invoice,
            'suppliers' => Supplier::where('company_id', $companyId)->orderBy('name')->get(['id', 'name', 'vat']),
            'categories' => Category::where('company_id', $companyId)->orderBy('name')->get(),
            'currencies' => Auth::user()->company->usableCurrencies(array_filter([$invoice->currency])),
        ]);
    }
}
