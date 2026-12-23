<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Models\Purchase;
use App\Services\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OAT;

class PurchaseCancelController extends PurchaseApiController
{
    #[OAT\Post(
        path: '/purchase/{id}/cancel',
        summary: 'Cancel a purchase order whose invoices are all drafts',
        security: [['bearerAuth' => []]],
        tags: ['Purchase'],
        parameters: [new OAT\Parameter(name: 'id', description: 'Purchase order ID', in: 'path', required: true, schema: new OAT\Schema(type: 'integer'))],
        responses: [
            new OAT\Response(response: 200, description: 'Purchase order cancelled'),
            new OAT\Response(response: 404, description: 'Purchase order not found'),
            new OAT\Response(response: 409, description: 'The order has confirmed invoices or is already cancelled'),
        ]
    )]
    public function cancel(Request $request, int $id, PurchaseOrderService $purchaseOrderService): JsonResponse
    {
        $purchase = Purchase::query()->ofCompany((int) $request->user()->company_id)->find($id);

        if ($purchase === null) {
            return response()->json(['message' => 'Purchase order not found'], 404);
        }

        return $this->respond(fn (): JsonResponse => response()->json(['purchase' => $purchaseOrderService->cancelOrder($purchase)->load('invoices')]));
    }
}
