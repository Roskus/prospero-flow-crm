<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Models\Purchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OAT;

class PurchaseReadController
{
    #[OAT\Get(
        path: '/purchase/{id}',
        summary: 'Purchase order with its supplier invoices, lines and payments',
        security: [['bearerAuth' => []]],
        tags: ['Purchase'],
        parameters: [new OAT\Parameter(name: 'id', description: 'Purchase order ID', in: 'path', required: true, schema: new OAT\Schema(type: 'integer'))],
        responses: [
            new OAT\Response(response: 200, description: 'Purchase order found', content: new OAT\JsonContent(properties: [new OAT\Property(property: 'purchase', ref: '#/components/schemas/Purchase')])),
            new OAT\Response(response: 404, description: 'Purchase order not found'),
        ]
    )]
    public function read(Request $request, int $id): JsonResponse
    {
        $purchase = Purchase::query()
            ->ofCompany((int) $request->user()->company_id)
            ->with(['invoices.items', 'invoices.payments'])
            ->find($id);

        if ($purchase === null) {
            return response()->json(['message' => 'Purchase order not found'], 404);
        }

        return response()->json(['purchase' => $purchase]);
    }
}
