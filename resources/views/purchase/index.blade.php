@extends('layouts.app')

@section('content')
@include('layouts.partials._header', ['title' => __('Purchases')])

<div class="d-flex flex-wrap gap-2 align-items-center mb-2">
    <form method="get" action="{{ route('purchase.index') }}" class="d-flex flex-wrap gap-2 align-items-center flex-grow-1">
        <label for="search" class="visually-hidden">{{ __('Search') }}</label>
        <input type="search" name="search" id="search" value="{{ $filters['search'] }}" placeholder="{{ __('Reference or invoice number') }}" class="form-control w-auto">
        <label for="supplier_id" class="visually-hidden">{{ __('Supplier') }}</label>
        <select name="supplier_id" id="supplier_id" class="form-select w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All suppliers') }}</option>
            @foreach($suppliers as $supplier)
                <option value="{{ $supplier->id }}" @selected($filters['supplier_id'] === $supplier->id)>{{ $supplier->name }}</option>
            @endforeach
        </select>
        @if($branches->isNotEmpty())
        <label for="branch_id" class="visually-hidden">{{ __('Branch') }}</label>
        <select name="branch_id" id="branch_id" class="form-select w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All branches') }}</option>
            @foreach($branches as $branch)
                <option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->code }} - {{ $branch->name }}</option>
            @endforeach
        </select>
        @endif
        <label for="status" class="visually-hidden">{{ __('Status') }}</label>
        <select name="status" id="status" class="form-select w-auto" onchange="this.form.submit()">
            <option value="">{{ __('All statuses') }}</option>
            @foreach([\App\Models\Purchase::OPEN => 'Open', \App\Models\Purchase::PAID => 'Paid', 'overdue' => 'Overdue', \App\Models\Purchase::CANCELLED => 'Cancelled'] as $value => $label)
                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
        <label for="from" class="visually-hidden">{{ __('Start date') }}</label>
        <input type="date" name="from" id="from" value="{{ $filters['from'] }}" class="form-control w-auto" title="{{ __('Start date') }}">
        <label for="to" class="visually-hidden">{{ __('End date') }}</label>
        <input type="date" name="to" id="to" value="{{ $filters['to'] }}" class="form-control w-auto" title="{{ __('End date') }}">
        <button type="submit" class="btn btn-outline-primary"><i class="las la-search"></i> {{ __('Search') }}</button>
    </form>
    @can('create purchase')
        <a href="{{ route('purchase.create') }}" class="btn btn-primary"><i class="las la-plus"></i> {{ __('New purchase order') }}</a>
    @endcan
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover table-condensed">
            <thead>
            <tr>
                <th scope="col">{{ __('Reference') }}</th>
                <th scope="col">{{ __('Supplier') }}</th>
                @if($branches->isNotEmpty())
                <th scope="col">{{ __('Branch') }}</th>
                @endif
                <th scope="col">{{ __('Order date') }}</th>
                <th scope="col">{{ __('Invoices') }}</th>
                <th scope="col" class="text-end">{{ __('Total') }}</th>
                <th scope="col" class="text-end">{{ __('Balance') }}</th>
                <th scope="col">{{ __('Status') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($purchases as $purchase)
            <tr>
                <td class="text-nowrap"><a href="{{ route('purchase.show', $purchase->id) }}">{{ $purchase->reference ?: '#'.$purchase->id }}</a></td>
                <td>{{ $purchase->supplier?->name }}</td>
                @if($branches->isNotEmpty())
                <td class="text-nowrap">{{ $purchase->branch?->name }}</td>
                @endif
                <td class="text-nowrap">{{ $purchase->order_date->format('d/m/Y') }}</td>
                <td>{{ $purchase->activeInvoices()->pluck('supplier_invoice_number')->implode(', ') }}</td>
                <td class="text-end text-nowrap">{{ \App\Helpers\CurrencyHelper::formatIn($purchase->invoicedTotal(), $purchase->currency) }}</td>
                <td class="text-end text-nowrap">{{ $purchase->isCancelled() ? '—' : \App\Helpers\CurrencyHelper::formatIn($purchase->balance(), $purchase->currency) }}</td>
                <td class="text-nowrap">
                    <span class="badge bg-{{ $purchase->getStatusBadgeClass() }}">{{ __($purchase->getStatusLabel()) }}</span>
                    @if($purchase->hasOverdueInvoice())
                        <span class="badge bg-danger">{{ __('Overdue') }}</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="text-center text-muted">{{ __('No purchases') }}</td>
            </tr>
            @endforelse
            </tbody>
            </table>
        </div>
        <div>
            {{ $purchases->links() }}
        </div>
    </div>
</div>
@endsection
