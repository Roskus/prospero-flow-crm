<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * A changed email, phone or website loses its verification, so the daily validation commands check it again.
 */
trait ResetsVerificationOnChange
{
    public static function bootResetsVerificationOnChange(): void
    {
        static::updating(function (self $model): void {
            foreach ($model->verificationFlags() as $column => [$flag, $unverifiedValue]) {
                if ($model->isDirty($column)) {
                    $model->setAttribute($flag, $unverifiedValue);
                }
            }
        });
    }

    /**
     * Verified columns of the model, each with its flag and the value that sends it back to validation.
     *
     * @return array<string, array{string, mixed}>
     */
    abstract protected function verificationFlags(): array;
}
