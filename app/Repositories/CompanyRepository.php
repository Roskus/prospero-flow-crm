<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Company;

class CompanyRepository
{
    public function save(array $data): ?Company
    {
        if (empty($data['id'])) {
            $company = new Company;
            $company->created_at = now();
        } else {
            $company = Company::withTrashed()->findOrFail($data['id']);
        }
        $company->name = $data['name'];
        $company->business_name = $data['business_name'] ?? null;
        $company->vat = $data['vat'] ?? null;
        $company->registration_number = $data['registration_number'] ?? null;
        $company->signature_html = ! empty($data['signature_html'])
            ? strip_tags($data['signature_html'], '<a><b><strong><i><em><u><br><p><div><span><ul><ol><li><img>')
            : null;
        $company->phone = $data['phone'] ?? null;
        $company->email = $data['email'] ?? null;
        $company->address = $company->address->merge($data);
        $company->currency = $data['currency'] ?? null;
        $company->website = $data['website'] ?? null;
        $company->last_order_number = (int) ($data['last_order_number'] ?? $company->last_order_number ?? 0);
        $company->inactivity_lock_time = (int) ($data['inactivity_lock_time'] ?? $company->inactivity_lock_time ?? config('session.inactivity_lock_time', 20));
        $company->vacation_days_per_year = (int) ($data['vacation_days_per_year'] ?? $company->vacation_days_per_year ?? 20);
        $company->personal_days_per_year = (int) ($data['personal_days_per_year'] ?? $company->personal_days_per_year ?? 2);
        $company->weekly_hours_full_time = (float) ($data['weekly_hours_full_time'] ?? $company->weekly_hours_full_time ?? 37.00);
        $company->dashboard_calendar_view = $data['dashboard_calendar_view'] ?? $company->dashboard_calendar_view ?? Company::CALENDAR_VIEW_MONTH;
        foreach (['track_stock', 'require_purchase_reference'] as $setting) {
            if (array_key_exists($setting, $data)) {
                $company->{$setting} = (bool) $data[$setting];
            }
        }
        if (array_key_exists('managed_companies_limit', $data)) {
            $company->managed_companies_limit = (int) $data['managed_companies_limit'];
        }
        if (array_key_exists('parent_company_id', $data)) {
            $company->parent_company_id = $data['parent_company_id'] ? (int) $data['parent_company_id'] : null;
        }
        $company->status = isset($data['status']) ? (int) $data['status'] : ($company->status ?? Company::ACTIVE);
        $company->updated_at = now();
        $company->save();

        if (isset($data['status']) && $company->status === Company::ACTIVE && $company->trashed()) {
            $company->restore();
        }

        return $company;
    }
}
