<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchase;

use App\Helpers\CurrencyHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Header of a purchase order. The reference rules depend on the company setting and live in PurchaseService.
 */
class PurchaseSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = Auth::user();

        return $user !== null && ($this->isMethod('PUT') || $this->route('id') !== null
            ? $user->can('update purchase')
            : $user->can('create purchase'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper(trim($this->input('currency')))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $companyId = Auth::user()->company_id;

        return [
            'supplier_id' => ['required', 'integer', Rule::exists('supplier', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'branch_id' => ['nullable', 'integer', Rule::exists('branch', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'reference' => ['nullable', 'string', 'max:50'],
            'order_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'currency' => ['required', 'string', Rule::in(CurrencyHelper::codes())],
            'estimated_goods_amount' => ['nullable', 'numeric', 'min:0', 'max:'.CurrencyHelper::MAX_AMOUNT],
            'estimated_shipping_amount' => ['nullable', 'numeric', 'min:0', 'max:'.CurrencyHelper::MAX_AMOUNT],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_date.required' => __('The order date is required.'),
            'order_date.before_or_equal' => __('The order date cannot be in the future.'),
            'estimated_goods_amount.min' => __('The estimated amount cannot be negative.'),
            'estimated_shipping_amount.min' => __('The estimated amount cannot be negative.'),
        ];
    }
}
