<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A number written with digits, an optional sign and an optional decimal point, as BCMath reads it: exponent
 * notation such as 1e2, which the numeric rule accepts, is rejected. Bounds stay with the min and max rules.
 */
class PlainDecimal implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return;
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', trim((string) $value)) !== 1) {
            $fail(__('The :attribute must be a plain decimal number.'));
        }
    }
}
