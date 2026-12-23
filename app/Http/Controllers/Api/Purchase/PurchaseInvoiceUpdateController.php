<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Requests\Purchase\PurchaseInvoiceSaveRequest;
use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OAT;

class PurchaseInvoiceUpdateController extends PurchaseApiController
{
    #[OAT\Put(
        path: '/purchase/invoice/{id}',
        summary: 'Update a draft supplier invoice and its lines',
        security: [['bearerAuth' => []]],
        requestBody: new OAT\RequestBody(required: true, content: new OAT\JsonContent(ref: '#/components/schemas/PurchaseInvoice')),
        tags: ['Purchase'],
        parameters: [new OAT\Parameter(name: 'id', description: 'Supplier invoice ID', in: 'path', required: true, schema: new OAT\Schema(type: 'integer'))],
        responses: [
            new OAT\Response(response: 200, description: 'Supplier invoice updated'),
            new OAT\Response(response: 404, description: 'Supplier invoice not found'),
            new OAT\Response(response: 409, description: 'The invoice is not a draft'),
            new OAT\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function update(PurchaseInvoiceSaveRequest $request, int $id, PurchaseInvoiceService $purchaseInvoiceService): JsonResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany((int) $request->user()->company_id)->with('purchase')->find($id);

        if ($invoice === null) {
            return response()->json(['message' => 'Supplier invoice not found'], 404);
        }

        return $this->respond(fn (): JsonResponse => response()->json([
            'invoice' => $purchaseInvoiceService->saveInvoice($invoice->purchase, $request->invoiceData(), $invoice),
        ]));
    }
}
