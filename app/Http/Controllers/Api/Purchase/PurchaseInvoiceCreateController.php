<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Requests\Purchase\ApiPurchaseInvoiceCreateRequest;
use App\Models\Purchase;
use App\Services\PurchaseInvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OAT;

class PurchaseInvoiceCreateController extends PurchaseApiController
{
    #[OAT\Post(
        path: '/purchase/invoice',
        summary: 'Add a supplier invoice to the purchase order given by purchase_id; send confirm=true to confirm it at once',
        security: [['bearerAuth' => []]],
        requestBody: new OAT\RequestBody(required: true, content: new OAT\JsonContent(ref: '#/components/schemas/PurchaseInvoice')),
        tags: ['Purchase'],
        responses: [
            new OAT\Response(response: 201, description: 'Supplier invoice created', content: new OAT\JsonContent(properties: [new OAT\Property(property: 'invoice', ref: '#/components/schemas/PurchaseInvoice')])),
            new OAT\Response(response: 404, description: 'Purchase order not found'),
            new OAT\Response(response: 409, description: 'The order is cancelled'),
            new OAT\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function create(ApiPurchaseInvoiceCreateRequest $request, PurchaseInvoiceService $purchaseInvoiceService): JsonResponse
    {
        $purchase = Purchase::query()->ofCompany((int) $request->user()->company_id)->find($request->integer('purchase_id'));

        if ($purchase === null) {
            return response()->json(['message' => 'Purchase order not found'], 404);
        }

        return $this->respond(function () use ($request, $purchase, $purchaseInvoiceService): JsonResponse {
            $invoice = DB::transaction(function () use ($request, $purchase, $purchaseInvoiceService) {
                $invoice = $purchaseInvoiceService->saveInvoice($purchase, $request->invoiceData());

                return $request->boolean('confirm') ? $purchaseInvoiceService->confirmInvoice($invoice) : $invoice;
            });

            return response()->json(['invoice' => $invoice->fresh(['items'])], 201);
        });
    }
}
