<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Requests\Purchase\ApiPurchasePaymentRequest;
use App\Models\Supplier;
use App\Services\PurchasePaymentService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OAT;

class PurchasePaymentCreateController extends PurchaseApiController
{
    #[OAT\Post(
        path: '/purchase/payment',
        summary: 'Register one supplier payment that settles one or more open invoices of the supplier, from one or several orders',
        security: [['bearerAuth' => []]],
        requestBody: new OAT\RequestBody(
            required: true,
            content: new OAT\JsonContent(
                required: ['supplier_id', 'invoices', 'payment_method'],
                properties: [
                    new OAT\Property(property: 'supplier_id', type: 'integer', example: 1),
                    new OAT\Property(property: 'invoices', type: 'array', items: new OAT\Items(properties: [
                        new OAT\Property(property: 'id', description: 'Supplier invoice ID', type: 'integer', example: 1),
                        new OAT\Property(property: 'amount', description: 'Amount settled in the order currency', type: 'number', example: 12.10),
                    ], type: 'object')),
                    new OAT\Property(property: 'payment_method', type: 'string', example: 'transfer'),
                    new OAT\Property(property: 'bank_account_id', description: 'Account the payment comes from; required for transfers', type: 'integer', example: 1),
                    new OAT\Property(property: 'currency', description: 'Payment currency, the order currency by default', type: 'string', example: 'GBP'),
                    new OAT\Property(property: 'exchange_rate', description: 'Rate of the payment currency, the current company rate by default', type: 'number', example: 1),
                    new OAT\Property(property: 'payment_date', type: 'string', format: 'date', example: '2026-12-22'),
                    new OAT\Property(property: 'reference', type: 'string', example: 'BANK-123'),
                    new OAT\Property(property: 'transaction_category_id', type: 'integer', example: 1),
                ],
                type: 'object'
            )
        ),
        tags: ['Purchase'],
        responses: [
            new OAT\Response(response: 201, description: 'Payment registered', content: new OAT\JsonContent(properties: [new OAT\Property(property: 'payment', ref: '#/components/schemas/Transaction')])),
            new OAT\Response(response: 404, description: 'Supplier or invoice not found'),
            new OAT\Response(response: 409, description: 'An invoice is a draft, cancelled or already paid'),
            new OAT\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function create(ApiPurchasePaymentRequest $request, PurchasePaymentService $purchasePaymentService): JsonResponse
    {
        $supplier = Supplier::withTrashed()->where('company_id', $request->user()->company_id)->find($request->integer('supplier_id'));

        if ($supplier === null) {
            return response()->json(['message' => 'Supplier not found'], 404);
        }

        return $this->respond(fn (): JsonResponse => response()->json([
            'payment' => $purchasePaymentService->register($supplier, $request->paymentData()),
        ], 201));
    }
}
