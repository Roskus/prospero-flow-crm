<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SupplierInvoiceValidateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()?->can('create transaction') ?? false;
    }

    public function rules(): array
    {
        $companyId = Auth::user()->company_id;

        return [
            'id' => ['required', 'integer'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('supplier', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'create_supplier' => ['nullable', 'boolean'],
            'supplier_name' => ['required_without:supplier_id', 'nullable', 'string', 'max:255'],
            'supplier_vat' => ['nullable', 'string', 'max:20'],
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'subtotal' => ['nullable', 'numeric'],
            'tax_amount' => ['nullable', 'numeric'],
            'total' => ['required', 'numeric'],
            'transaction_category_id' => ['nullable', 'integer', Rule::exists('transaction_category', 'id')->where('company_id', $companyId)],
            'items' => ['nullable', 'array'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric'],
            'items.*.unit_price' => ['nullable', 'numeric'],
            'items.*.tax' => ['nullable', 'numeric'],
            'items.*.amount' => ['nullable', 'numeric'],
        ];
    }
}
