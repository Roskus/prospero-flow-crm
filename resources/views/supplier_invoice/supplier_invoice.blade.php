@extends('layouts.app')

@section('content')
    @include('layouts.partials._header', ['title' => __('Review invoice').' '.$invoice->original_name])
    @include('layouts.partials._errors')

    @if($invoice->duplicateOf)
        <div class="alert alert-info">
            <i class="las la-copy"></i> {{ __('Looks like a duplicate of') }}
            <a href="{{ url('/supplier/purchase/file/'.$invoice->duplicate_of_id) }}" target="_blank">{{ $invoice->duplicateOf->original_name }}</a>
            ({{ $invoice->duplicateOf->status->label() }})
        </div>
    @elseif($invoice->error)
        <div class="alert alert-warning">{{ $invoice->error }}</div>
    @endif

    <div class="row">
        <div class="col-12 col-lg-6 mb-3">
            @if(str_ends_with(strtolower($invoice->file), '.xml'))
                <a href="{{ url('/supplier/purchase/file/'.$invoice->id) }}" target="_blank" class="btn btn-outline-secondary">{{ __('View file') }}</a>
            @elseif(str_ends_with(strtolower($invoice->file), '.pdf'))
                <iframe src="{{ url('/supplier/purchase/file/'.$invoice->id) }}" class="w-100 border" style="height: 80vh"></iframe>
            @else
                <img src="{{ url('/supplier/purchase/file/'.$invoice->id) }}" alt="{{ $invoice->original_name }}" class="img-fluid border">
            @endif
        </div>

        <div class="col-12 col-lg-6">
            <form method="POST" action="{{ url('/supplier/purchase/validate') }}" class="card">
                @csrf
                <input type="hidden" name="id" value="{{ $invoice->id }}">
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-12">
                            <label for="supplier_id">{{ __('Supplier') }}</label>
                            <select name="supplier_id" id="supplier_id" class="form-select"
                                    onchange="document.getElementById('new-supplier').classList.toggle('d-none', this.value !== '')">
                                <option value="">{{ __('New supplier') }}</option>
                                @foreach($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected(old('supplier_id', $invoice->supplier_id) == $supplier->id)>{{ $supplier->name }} {{ $supplier->vat ? '('.$supplier->vat.')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div id="new-supplier" class="col-12 @if(old('supplier_id', $invoice->supplier_id)) d-none @endif">
                            <div class="alert alert-warning mb-0 py-2">
                                <i class="las la-user-plus"></i> {{ __('The supplier does not exist in the CRM') }}
                                <div class="form-check mt-1">
                                    <input type="hidden" name="create_supplier" value="0">
                                    <input type="checkbox" name="create_supplier" id="create_supplier" value="1" class="form-check-input" @checked(old('create_supplier', true))>
                                    <label for="create_supplier" class="form-check-label">{{ __('Create the supplier when validating') }}</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-8">
                            <label for="supplier_name">{{ __('Supplier name') }}</label>
                            <input type="text" name="supplier_name" id="supplier_name" maxlength="255" class="form-control" value="{{ old('supplier_name', $invoice->supplier_name) }}">
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="supplier_vat">{{ __('VAT') }}</label>
                            <input type="text" name="supplier_vat" id="supplier_vat" maxlength="20" class="form-control" value="{{ old('supplier_vat', $invoice->supplier_vat) }}">
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="invoice_number">{{ __('Invoice number') }}</label>
                            <input type="text" name="invoice_number" id="invoice_number" maxlength="60" class="form-control" value="{{ old('invoice_number', $invoice->invoice_number) }}">
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="issue_date">{{ __('Issue date') }} <span class="text-danger">*</span></label>
                            <input type="date" name="issue_date" id="issue_date" required class="form-control" value="{{ old('issue_date', $invoice->issue_date?->format('Y-m-d')) }}">
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="due_date">{{ __('Due date') }}</label>
                            <input type="date" name="due_date" id="due_date" class="form-control" value="{{ old('due_date', $invoice->due_date?->format('Y-m-d')) }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="subtotal">{{ __('Subtotal') }}</label>
                            <input type="number" step="0.01" name="subtotal" id="subtotal" class="form-control" value="{{ old('subtotal', $invoice->subtotal) }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="tax_amount">{{ __('Tax') }}</label>
                            <input type="number" step="0.01" name="tax_amount" id="tax_amount" class="form-control" value="{{ old('tax_amount', $invoice->tax_amount) }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="total">{{ __('Total') }} <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="total" id="total" required class="form-control fw-bold" value="{{ old('total', $invoice->total) }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="currency">{{ __('Currency') }}</label>
                            <select name="currency" id="currency" class="form-select">
                                @foreach($currencies as $currency)
                                    <option value="{{ strtoupper($currency->id) }}" @selected(strtoupper($currency->id) === strtoupper((string) old('currency', $invoice->currency ?? auth()->user()->company->currency)))>{{ strtoupper($currency->id) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="transaction_category_id">{{ __('Category') }}</label>
                            <select name="transaction_category_id" id="transaction_category_id" class="form-select">
                                <option value=""></option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" @selected(old('transaction_category_id') == $category->id)>{{ __($category->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <h6 class="mt-4">{{ __('Lines') }}</h6>
                    <table class="table table-sm align-middle" id="items">
                        <thead>
                            <tr>
                                <th>{{ __('Description') }}</th>
                                <th style="width: 12%">{{ __('Quantity') }}</th>
                                <th style="width: 15%">{{ __('Price') }}</th>
                                <th style="width: 10%">{{ __('Tax') }} %</th>
                                <th style="width: 15%">{{ __('Amount') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(old('items', $invoice->items->toArray()) as $i => $item)
                                @include('supplier_invoice._item', ['i' => $i, 'item' => $item])
                            @endforeach
                        </tbody>
                    </table>
                    <template id="item-template">@include('supplier_invoice._item', ['i' => '__i__', 'item' => []])</template>
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            onclick="document.querySelector('#items tbody').insertAdjacentHTML('beforeend', document.getElementById('item-template').innerHTML.replaceAll('__i__', Date.now()))">
                        <i class="las la-plus"></i> {{ __('Add line') }}
                    </button>
                </div>
                <div class="card-footer d-flex gap-2">
                    <button type="submit" class="btn btn-success"><i class="las la-check"></i> {{ __('Validate and create expense') }}</button>
                    <a href="{{ url('/supplier/purchase') }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
                    <button type="submit" form="reject-form" class="btn btn-outline-danger ms-auto"><i class="las la-ban"></i> {{ __('Reject') }}</button>
                </div>
            </form>
            <form method="POST" action="{{ url('/supplier/purchase/reject/'.$invoice->id) }}" id="reject-form">@csrf</form>
        </div>
    </div>
@endsection
