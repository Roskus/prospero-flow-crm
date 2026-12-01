<?php

declare(strict_types=1);

namespace App\Traits;

trait HasImportColumns
{
    private const array SKIP_COLUMNS = [
        'id', 'company_id', 'seller_id', 'source_id',
        'created_at', 'updated_at',
        'created_by', 'updated_by', 'deleted_by', 'deleted_at',
        'latitude', 'longitude', 'opt_in',
        'phone_verified', 'phone2_verified', 'mobile_verified', 'email_verified', 'website_verified',
    ];

    private const array DATE_COLUMNS = [
        'dob', 'schedule_contact',
    ];
}
