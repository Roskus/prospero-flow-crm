<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of an uploaded supplier invoice: the cron moves it from Uploaded to Pending (or Duplicate / Failed)
 * and a person validates or rejects it.
 */
enum SupplierInvoiceStatus: string
{
    case Uploaded = 'uploaded';
    case Pending = 'pending';
    case Duplicate = 'duplicate';
    case Failed = 'failed';
    case Validated = 'validated';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => __('Queued'),
            self::Pending => __('Pending validation'),
            self::Duplicate => __('Duplicated'),
            self::Failed => __('Failed'),
            self::Validated => __('Validated'),
            self::Rejected => __('Rejected'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Uploaded => 'text-bg-secondary',
            self::Pending => 'text-bg-warning',
            self::Duplicate => 'text-bg-info',
            self::Failed => 'text-bg-danger',
            self::Validated => 'text-bg-success',
            self::Rejected => 'text-bg-dark',
        };
    }

    /**
     * Statuses a person can still edit and validate.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Duplicate, self::Failed]);
    }
}
