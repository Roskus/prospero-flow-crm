<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchase;

use App\Helpers\CurrencyHelper;
use App\Rules\PlainDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Supplier invoice with its lines. Uniqueness of the number and the order rules live in PurchaseInvoiceService.
 */
class PurchaseInvoiceSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        if ($this->boolean('confirm') && ! $user->can('update purchase')) {
            return false;
        }

        return $user->can('create purchase') || $user->can('update purchase');
    }

    /**
     * Rows left empty in the form (no product, description or cost) are dropped.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (is_array($items)) {
            $this->merge(['items' => array_values(array_filter($items, fn ($item): bool => is_array($item)
                && (! empty($item['product_id']) || trim((string) ($item['description'] ?? '')) !== '' || ($item['unit_cost'] ?? '') !== ''),
            ))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $companyId = Auth::user()->company_id;

        return [
            'supplier_invoice_number' => ['required', 'string', 'max:50'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'exchange_rate' => ['nullable', new PlainDecimal, 'numeric', 'gt:0', 'max:9999999999'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp'],
            'confirm' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('product', 'id')->where('company_id', $companyId)],
            'items.*.description' => ['nullable', 'required_without:items.*.product_id', 'string', 'max:255'],
            'items.*.quantity' => ['required', new PlainDecimal, 'numeric', 'gt:0', 'max:999999999'],
            'items.*.unit_cost' => ['required', new PlainDecimal, 'numeric', 'min:0', 'max:'.CurrencyHelper::MAX_AMOUNT],
            'items.*.discount' => ['nullable', new PlainDecimal, 'numeric', 'min:0', 'max:100'],
            'items.*.tax' => ['nullable', new PlainDecimal, 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'due_date.after_or_equal' => __('The due date cannot be earlier than the issue date.'),
            'items.required' => __('The invoice needs at least one line'),
            'items.*.description.required_without' => __('Choose a product or write a description'),
            'items.*.product_id.exists' => __('The product does not belong to the company'),
        ];
    }

    /**
     * @return array{supplier_invoice_number: string, issue_date: string, due_date: ?string, exchange_rate: mixed, items: list<array<string, mixed>>, attachment: mixed}
     */
    public function invoiceData(): array
    {
        return [
            'supplier_invoice_number' => (string) $this->validated('supplier_invoice_number'),
            'issue_date' => (string) $this->validated('issue_date'),
            'due_date' => $this->validated('due_date'),
            'exchange_rate' => $this->validated('exchange_rate'),
            'items' => array_values($this->validated('items')),
            'attachment' => $this->file('attachment'),
        ];
    }
}
