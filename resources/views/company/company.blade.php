@extends('layouts.app')

@section('content')
<header>
   <h1>{{ __('Company') }}</h1>
</header>

    <form method="post" action="{{ url('/company/save') }}" class="form" enctype="multipart/form-data">
    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('Details') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col">
                    <label for="name" class="label-control">{{ __('Name') }}
                        <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="name" id="name" value="{{ old('name', $company->name) }}" maxlength="80"
                           required="required" class="form-control">
                </div>
                <div class="col">
                    <label for="business_name" class="label-control">{{ __('Business name') }}</label>
                    <input type="text" name="business_name" id="business_name"
                           value="{{ old('business_name', $company->business_name) }}" maxlength="80"
                           required="required" class="form-control">
                </div>
            </div>
            <div class="row">
                <div class="col form-group">
                    <label for="phone" class="label-control">{{ __('Phone') }}</label>
                    <input type="tel" name="phone" id="phone" value="{{ old('phone', $company->phone) }}" maxlength="15"
                           class="form-control">
                </div>

                <div class="col form-group">
                    <label for="email" class="label-control">E-mail <span class="text-danger">*</span></label>
                    <input type="email" name="email" id="email" value="{{ old('email', $company->email) }}"
                           maxlength="254" required="required" class="form-control">
                </div>
            </div>
            <div class="row">
                <div class="col">
                    <label for="vat" class="label-control">{{ __('Tax identification') }}</label>
                    <input type="text" name="vat" id="vat" value="{{ old('vat', $company->vat) }}" maxlength="20"
                           class="form-control">
                </div>
                <div class="col">
                    <label for="registration_number" class="label-control">{{ __('Company registration number') }}</label>
                    <input type="text" name="registration_number" id="registration_number" value="{{ old('registration_number', $company->registration_number) }}" maxlength="30"
                           class="form-control">
                </div>
                <div class="col form-group">
                    @include('components.currency', ['currency' => old('currency', $company->currency), 'required' => true])
                </div>
            </div>
            @role('SuperAdmin')
            <div class="row">
                <div class="col form-group">
                    <label for="status" class="label-control">{{ __('Status') }}</label>
                    <select name="status" id="status" class="form-select">
                        <option value="{{ \App\Models\Company::ACTIVE }}" @selected((int) old('status', $company->status ?? \App\Models\Company::ACTIVE) === \App\Models\Company::ACTIVE)>{{ __('Active') }}</option>
                        <option value="{{ \App\Models\Company::INACTIVE }}" @selected((int) old('status', $company->status ?? \App\Models\Company::ACTIVE) === \App\Models\Company::INACTIVE)>{{ __('Inactive') }}</option>
                    </select>
                </div>
            </div>
            <div class="row">
                <div class="col form-group">
                    <label for="managed_companies_limit" class="label-control">{{ __('Companies quota') }}</label>
                    <input type="number" name="managed_companies_limit" id="managed_companies_limit" min="0" max="65535"
                           value="{{ old('managed_companies_limit', $company->managed_companies_limit ?? 0) }}"
                           class="form-control">
                    <small class="form-text text-muted">
                        {{ __('How many client companies a MultiCompanyAdmin of this company can create.') }}
                        @if($company->exists && $company->managed_companies_limit > 0)
                            {{ __('Used: :used', ['used' => $company->usedClientQuota()]) }}
                        @endif
                    </small>
                </div>
                <div class="col form-group">
                    <label for="parent_company_id" class="label-control">{{ __('Managed by') }}</label>
                    <select name="parent_company_id" id="parent_company_id" class="form-select">
                        <option value="">{{ __('None') }}</option>
                        @foreach($parentCompanies as $parentCompany)
                            <option value="{{ $parentCompany->id }}" @selected((int) old('parent_company_id', $company->parent_company_id) === $parentCompany->id)>{{ $parentCompany->name }}</option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted">{{ __('Parent company of this client company; it counts against its quota.') }}</small>
                </div>
            </div>
            @endrole
            <div class="row">
                <div class="col form-group">
                    <label for="website" class="label-control">{{ __('Website') }}</label>
                    <input type="url" name="website" id="website" value="{{ old('website', $company->website) }}"
                           class="form-control">
                </div>
            </div>
        </div><!--./card-body-->
    </div><!--./card-->

    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('Address') }}</span>
        </div>
        <div class="card-body">
            @include('components.address.form', ['address' => $company->address, 'required' => true])
            @if($company->exists && $company->id === (int) Auth::user()->company_id)
                <small class="form-text text-muted">
                    {{ __('Legal address of the company. The address of each location is managed in') }}
                    <a href="{{ url('/branch') }}">{{ __('Branches') }}</a>.
                </small>
            @endif
        </div>
    </div>
    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('Orders') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 form-group">
                    <label for="last_order_number" class="label-control">{{ __('Last order number') }}</label>
                    <input type="number" name="last_order_number" id="last_order_number" min="0"
                           value="{{ old('last_order_number', $company->last_order_number) }}"
                           class="form-control">
                    <small class="form-text text-muted">{{ __('The next order will be assigned number') }} {{ ($company->last_order_number ?? 0) + 1 }}.</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('Security') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 form-group">
                    <label for="inactivity_lock_time" class="label-control">{{ __('Inactivity lock time') }}</label>
                    <input type="number" name="inactivity_lock_time" id="inactivity_lock_time" min="1" max="1440"
                           value="{{ old('inactivity_lock_time', $company->inactivity_lock_time) }}"
                           class="form-control">
                    <small class="form-text text-muted">{{ __('Minutes before screen lock on inactivity') }}</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('HR Settings') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 form-group">
                    <label for="vacation_days_per_year" class="label-control">{{ __('Vacation days per year') }}</label>
                    <input type="number" name="vacation_days_per_year" id="vacation_days_per_year" min="0" max="60"
                           value="{{ old('vacation_days_per_year', $company->vacation_days_per_year) }}"
                           class="form-control">
                </div>
                <div class="col-md-3 form-group">
                    <label for="personal_days_per_year" class="label-control">{{ __('Personal days per year') }}</label>
                    <input type="number" name="personal_days_per_year" id="personal_days_per_year" min="0" max="30"
                           value="{{ old('personal_days_per_year', $company->personal_days_per_year) }}"
                           class="form-control">
                </div>
                <div class="col-md-3 form-group">
                    <label for="weekly_hours_full_time" class="label-control">{{ __('Weekly hours full time') }}</label>
                    <input type="number" step="0.5" name="weekly_hours_full_time" id="weekly_hours_full_time" min="1" max="168"
                           value="{{ old('weekly_hours_full_time', $company->weekly_hours_full_time) }}"
                           class="form-control">
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('Purchases') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6 form-group">
                    <div class="form-check form-switch">
                        <input type="hidden" name="track_stock" value="0">
                        <input type="checkbox" name="track_stock" id="track_stock" value="1" class="form-check-input" @checked(old('track_stock', $company->exists ? $company->track_stock : true))>
                        <label for="track_stock" class="form-check-label">{{ __('Track stock') }}</label>
                    </div>
                    <small class="form-text text-muted">{{ __('Confirmed supplier invoices add their products to the stock and update the product cost') }}</small>
                </div>
                <div class="col-md-6 form-group">
                    <div class="form-check form-switch">
                        <input type="hidden" name="require_purchase_reference" value="0">
                        <input type="checkbox" name="require_purchase_reference" id="require_purchase_reference" value="1" class="form-check-input" @checked(old('require_purchase_reference', $company->exists ? $company->require_purchase_reference : true))>
                        <label for="require_purchase_reference" class="form-check-label">{{ __('Require purchase reference') }}</label>
                    </div>
                    <small class="form-text text-muted">{{ __('Purchase orders cannot be saved without the order reference of the supplier') }}</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-header">
            <span class="card-title">{{ __('Dashboard') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 form-group">
                    <label for="dashboard_calendar_view" class="label-control">{{ __('Calendar view') }}</label>
                    <select name="dashboard_calendar_view" id="dashboard_calendar_view" class="form-select">
                        @foreach([\App\Models\Company::CALENDAR_VIEW_MONTH => __('Monthly'), \App\Models\Company::CALENDAR_VIEW_WEEK => __('Weekly')] as $calendarView => $calendarViewLabel)
                            <option value="{{ $calendarView }}" @selected(old('dashboard_calendar_view', $company->dashboard_calendar_view ?? \App\Models\Company::CALENDAR_VIEW_MONTH) === $calendarView)>{{ $calendarViewLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title">{{ __('Customize') }}</span>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col form-group">
                    <label for="logo" class="label-control">Logo</label>
                    <input type="file" name="logo" id="logo" accept="image/png, image/gif, image/jpeg, image/webp, image/svg+xml" class="form-control">
                    @if($company->logo)
                        <img src="/storage/company/{{ \Illuminate\Support\Str::slug($company->name, '_') }}/{{ $company->logo }}"
                             alt="{{ config('app.name') }}" class="logo">
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="col form-group">
                    <label for="signature_html">{{ __('Signature') }}</label>
                    <textarea name="signature_html" id="signature_html">{!! (!empty($company->signature_html)) ? $company->signature_html : old('signature_html','') !!}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-2">
        <div class="card-body">
            <div class="form-group mt-2">
                <a class="btn btn-secondary" href="{{ url('/company')}}">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary"><span class=""></span> {{ __('Save') }}</button>
            </div>
        </div>
    </div>
    <input type="hidden" name="id" id="company-id" value="{{ $company->id }}">
    {{ csrf_field() }}
    </form>
    @push('scripts')
        @include('components.html_editor', ['id' => 'signature_html', 'placeholder' => 'Email signature'])
    @endpush
@endsection
