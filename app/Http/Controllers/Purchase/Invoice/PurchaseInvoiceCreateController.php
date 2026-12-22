<?php

declare(strict_types=1);

namespace App\Http\Controllers\Purchase\Invoice;

use App\Http\Controllers\MainController;
use App\Models\Purchase;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PurchaseInvoiceCreateController extends MainController
{
    public function create(Request $request, int $id): View
    {
        $purchase = Purchase::query()->ofCompany($request->user()->company_id)->with('supplier')->findOrFail($id);

        abort_if($purchase->isCancelled(), 409, __('A cancelled purchase order cannot receive invoices'));

        return view('purchase.invoice.invoice', [
            'purchase' => $purchase,
            'invoice' => new PurchaseInvoice([
                'issue_date' => today(),
                'due_date' => today()->addDays(30),
            ]),
            'companyCurrency' => strtoupper((string) $request->user()->company->currency),
        ]);
    }
}
