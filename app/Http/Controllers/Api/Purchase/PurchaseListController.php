<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Controllers\Api\ApiController;
use App\Models\Purchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OAT;

class PurchaseListController extends ApiController
{
    #[OAT\Get(
        path: '/purchase',
        summary: 'Purchase orders of the company with their supplier invoices',
        security: [['bearerAuth' => []]],
        tags: ['Purchase'],
        parameters: [
            new OAT\Parameter(name: 'supplier_id', description: 'Supplier ID', in: 'query', required: false, schema: new OAT\Schema(type: 'integer')),
            new OAT\Parameter(name: 'status', description: 'open, paid, cancelled or overdue', in: 'query', required: false, schema: new OAT\Schema(type: 'string')),
            new OAT\Parameter(name: 'search', description: 'Text contained in the reference or in an invoice number', in: 'query', required: false, schema: new OAT\Schema(type: 'string')),
            new OAT\Parameter(ref: '#/components/parameters/Page'),
            new OAT\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OAT\Response(
                response: 200,
                description: 'Purchase orders retrieved successfully',
                content: new OAT\JsonContent(
                    properties: [
                        new OAT\Property(property: 'count', description: 'Total number of results', type: 'integer', example: 1),
                        new OAT\Property(property: 'purchases', description: 'Results of the page', type: 'array', items: new OAT\Items(ref: '#/components/schemas/Purchase')),
                    ],
                    type: 'object',
                    allOf: [new OAT\Schema(ref: '#/components/schemas/Pagination')]
                )
            ),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $purchases = Purchase::searchByCompany((int) $request->user()->company_id, [
            'supplier_id' => $request->integer('supplier_id') ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'search' => $request->string('search')->trim()->limit(100, '')->toString() ?: null,
        ])
            ->with('invoices')
            ->paginate($this->itemsPerPage($request));

        return $this->paginatedListResponse('purchases', $purchases);
    }
}
