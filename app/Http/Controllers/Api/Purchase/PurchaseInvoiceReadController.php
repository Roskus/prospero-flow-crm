<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Models\Purchase\Invoice as PurchaseInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OAT;

class PurchaseInvoiceReadController
{
    #[OAT\Get(
        path: '/purchase/invoice/{id}',
        summary: 'Supplier invoice with its lines and payments',
        security: [['bearerAuth' => []]],
        tags: ['Purchase'],
        parameters: [new OAT\Parameter(name: 'id', description: 'Supplier invoice ID', in: 'path', required: true, schema: new OAT\Schema(type: 'integer'))],
        responses: [
            new OAT\Response(response: 200, description: 'Supplier invoice found', content: new OAT\JsonContent(properties: [new OAT\Property(property: 'invoice', ref: '#/components/schemas/PurchaseInvoice')])),
            new OAT\Response(response: 404, description: 'Supplier invoice not found'),
        ]
    )]
    public function read(Request $request, int $id): JsonResponse
    {
        $invoice = PurchaseInvoice::query()
            ->ofCompany((int) $request->user()->company_id)
            ->with(['items', 'payments'])
            ->find($id);

        if ($invoice === null) {
            return response()->json(['message' => 'Supplier invoice not found'], 404);
        }

        return response()->json(['invoice' => $invoice]);
    }
}
