<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Requests\Purchase\PurchaseSaveRequest;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OAT;

class PurchaseCreateController extends PurchaseApiController
{
    #[OAT\Post(
        path: '/purchase',
        summary: 'Create a purchase order',
        security: [['bearerAuth' => []]],
        requestBody: new OAT\RequestBody(required: true, content: new OAT\JsonContent(ref: '#/components/schemas/Purchase')),
        tags: ['Purchase'],
        responses: [
            new OAT\Response(response: 201, description: 'Purchase order created'),
            new OAT\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function create(PurchaseSaveRequest $request, PurchaseOrderService $purchaseOrderService): JsonResponse
    {
        return $this->respond(fn (): JsonResponse => response()->json([
            'purchase' => $purchaseOrderService->saveOrder($request->user()->company, $request->validated())->load('invoices'),
        ], 201));
    }
}
