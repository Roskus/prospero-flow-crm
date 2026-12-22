<?php

declare(strict_types=1);

namespace App\Http\Requests\Purchase;

/**
 * The API names the purchase order in the body instead of the URL.
 */
class ApiPurchaseInvoiceCreateRequest extends PurchaseInvoiceSaveRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'purchase_id' => ['required', 'integer'],
            ...parent::rules(),
        ];
    }
}
