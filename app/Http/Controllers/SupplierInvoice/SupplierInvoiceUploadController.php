<?php

declare(strict_types=1);

namespace App\Http\Controllers\SupplierInvoice;

use App\Http\Controllers\MainController;
use App\Http\Requests\SupplierInvoiceUploadRequest;
use App\Services\SupplierInvoice\SupplierInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class SupplierInvoiceUploadController extends MainController
{
    public function upload(SupplierInvoiceUploadRequest $request, SupplierInvoiceService $service): RedirectResponse
    {
        $skipped = collect($request->file('files'))
            ->reject(fn ($file) => $service->upload($file, (int) Auth::user()->company_id, (int) Auth::id()))
            ->map(fn ($file) => $file->getClientOriginalName());

        return redirect('/supplier/purchase')
            ->with('success', __('Invoices uploaded, they will be read in a few minutes'))
            ->with('skipped', $skipped->all());
    }
}
