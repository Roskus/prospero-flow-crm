<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Enums\SupplierInvoiceStatus;
use App\Http\Controllers\MainController;
use App\Models\SupplierInvoice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SupplierInvoiceIndexController extends MainController
{
    public function index(Request $request): View
    {
        $status = SupplierInvoiceStatus::tryFrom((string) $request->query('status'));

        return view('supplier_invoice.index', [
            'status' => $status,
            'invoices' => SupplierInvoice::where('company_id', Auth::user()->company_id)
                ->when($status, fn ($query) => $query->where('status', $status))
                ->with('supplier')
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }
}
