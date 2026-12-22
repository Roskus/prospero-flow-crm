<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Purchase;

use App\Http\Controllers\Api\ApiController;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Purchase API controllers answer 409 when the status of the order or invoice does not allow the operation.
 */
abstract class PurchaseApiController extends ApiController
{
    /**
     * Error keys the purchase services use for status rules rather than for fields.
     */
    private const array CONFLICT_KEYS = ['purchase', 'invoice'];

    /**
     * @param  Closure(): JsonResponse  $operation
     *
     * @throws ValidationException when a field is not valid
     */
    protected function respond(Closure $operation): JsonResponse
    {
        try {
            return $operation();
        } catch (ValidationException $exception) {
            $conflict = array_intersect_key($exception->errors(), array_flip(self::CONFLICT_KEYS));

            if ($conflict === []) {
                throw $exception;
            }

            return response()->json(['message' => collect($conflict)->flatten()->first()], 409);
        }
    }
}
