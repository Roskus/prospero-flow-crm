<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchase;

use App\Helpers\CurrencyHelper;
use App\Models\Transaction;
use App\Rules\PlainDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * One payment that settles several open invoices of a supplier. Balances and ownership are checked in PurchasePaymentService.
 */
class PurchasePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()?->can('pay purchase') ?? false;
    }

    /**
     * Only the ticked invoices of the form are paid. Rows keep their form position, so errors and old input go
     * back to the row they came from.
     */
    protected function prepareForValidation(): void
    {
        $invoices = $this->input('invoices');

        if (is_array($invoices)) {
            $this->merge(['invoices' => array_filter($invoices, fn ($row): bool => is_array($row) && ! empty($row['id']))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'invoices' => ['required', 'array', 'min:1', 'max:200'],
            'invoices.*.id' => ['required', 'integer', 'distinct'],
            'invoices.*.amount' => ['required', new PlainDecimal, 'numeric', 'gt:0', 'max:'.CurrencyHelper::MAX_AMOUNT],
            'payment_method' => ['required', 'string', Rule::in(array_keys(Transaction::PAYMENT_METHODS))],
            'bank_account_id' => ['nullable', 'integer'],
            'transaction_category_id' => ['nullable', 'integer'],
            'currency' => ['nullable', 'string', Rule::in(CurrencyHelper::codes())],
            'exchange_rate' => ['nullable', new PlainDecimal, 'numeric', 'gt:0', 'max:9999999999'],
            'payment_date' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:80'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }

    public function messages(): array
    {
        return [
            'invoices.required' => __('Choose at least one invoice to pay'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentData(): array
    {
        return [...$this->safe()->except('attachment'), 'attachment' => $this->file('attachment')];
    }
}
