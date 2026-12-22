<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Models\Purchase\Invoice as PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OAT;

class PurchaseInvoiceCancelController extends PurchaseApiController
{
    #[OAT\Post(
        path: '/purchase/invoice/{id}/cancel',
        summary: 'Cancel a supplier invoice without payments; takes back the stock its confirmation added',
        security: [['bearerAuth' => []]],
        tags: ['Purchase'],
        parameters: [new OAT\Parameter(name: 'id', description: 'Supplier invoice ID', in: 'path', required: true, schema: new OAT\Schema(type: 'integer'))],
        responses: [
            new OAT\Response(response: 200, description: 'Supplier invoice cancelled'),
            new OAT\Response(response: 404, description: 'Supplier invoice not found'),
            new OAT\Response(response: 409, description: 'The invoice has payments or is already cancelled'),
        ]
    )]
    public function cancel(Request $request, int $id, PurchaseInvoiceService $purchaseInvoiceService): JsonResponse
    {
        $invoice = PurchaseInvoice::query()->ofCompany((int) $request->user()->company_id)->find($id);

        if ($invoice === null) {
            return response()->json(['message' => 'Supplier invoice not found'], 404);
        }

        return $this->respond(fn (): JsonResponse => response()->json(['invoice' => $purchaseInvoiceService->cancelInvoice($invoice)->fresh(['items'])]));
    }
}
