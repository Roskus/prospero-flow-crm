<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchase;

/**
 * The API names the supplier in the body instead of the URL.
 */
class ApiPurchasePaymentRequest extends PurchasePaymentRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer'],
            ...parent::rules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentData(): array
    {
        return collect(parent::paymentData())->except('supplier_id')->all();
    }
}
