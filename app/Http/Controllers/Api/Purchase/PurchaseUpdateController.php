<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Requests\Purchase\PurchaseSaveRequest;
use App\Models\Purchase;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OAT;

class PurchaseUpdateController extends PurchaseApiController
{
    #[OAT\Put(
        path: '/purchase/{id}',
        summary: 'Update an open purchase order',
        security: [['bearerAuth' => []]],
        requestBody: new OAT\RequestBody(required: true, content: new OAT\JsonContent(ref: '#/components/schemas/Purchase')),
        tags: ['Purchase'],
        parameters: [new OAT\Parameter(name: 'id', description: 'Purchase order ID', in: 'path', required: true, schema: new OAT\Schema(type: 'integer'))],
        responses: [
            new OAT\Response(response: 200, description: 'Purchase order updated'),
            new OAT\Response(response: 404, description: 'Purchase order not found'),
            new OAT\Response(response: 409, description: 'The order is not open'),
            new OAT\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function update(PurchaseSaveRequest $request, int $id, PurchaseOrderService $purchaseOrderService): JsonResponse
    {
        $purchase = Purchase::query()->ofCompany((int) $request->user()->company_id)->find($id);

        if ($purchase === null) {
            return response()->json(['message' => 'Purchase order not found'], 404);
        }

        return $this->respond(fn (): JsonResponse => response()->json([
            'purchase' => $purchaseOrderService->saveOrder($request->user()->company, $request->validated(), $purchase)->load('invoices'),
        ]));
    }
}
