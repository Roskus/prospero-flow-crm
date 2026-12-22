<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchase;

use App\Helpers\CurrencyHelper;
use App\Models\Purchase;
use App\Rules\PlainDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Header of a purchase order. The reference rules depend on the company setting and live in PurchaseOrderService.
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
        $current = $this->currentPurchase();

        return [
            'supplier_id' => ['required', 'integer', $this->liveOrCurrent('supplier', $companyId, $current?->supplier_id)],
            'branch_id' => ['nullable', 'integer', $this->liveOrCurrent('branch', $companyId, $current?->branch_id)],
            'reference' => ['nullable', 'string', 'max:50'],
            'order_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'currency' => ['required', 'string', Rule::in(CurrencyHelper::codes())],
            'estimated_goods_amount' => ['nullable', new PlainDecimal, 'numeric', 'min:0', 'max:'.CurrencyHelper::MAX_AMOUNT],
            'estimated_shipping_amount' => ['nullable', new PlainDecimal, 'numeric', 'min:0', 'max:'.CurrencyHelper::MAX_AMOUNT],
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

    /**
     * The order being edited, whose supplier and branch stay valid after they are deleted.
     */
    private function currentPurchase(): ?Purchase
    {
        $id = $this->route('id');

        return $id === null ? null : Purchase::query()->ofCompany((int) Auth::user()->company_id)->find((int) $id);
    }

    /**
     * A live row of the company, or the deleted one the order already uses.
     */
    private function liveOrCurrent(string $table, int $companyId, ?int $currentId): Exists
    {
        return Rule::exists($table, 'id')
            ->where('company_id', $companyId)
            ->where(fn ($query) => $query->whereNull('deleted_at')->when($currentId !== null, fn ($query) => $query->orWhere('id', $currentId)));
    }
}
