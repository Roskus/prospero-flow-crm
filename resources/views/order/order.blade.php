@extends('layouts.app')

@section('content')
<header>
   <h1>{{ __('Order') }}</h1>
</header>

<div class="card">
    <div class="card-body">
    <form method="post" id="order-form" action="{{ url('/order/save') }}">
    @csrf
    <input type="hidden" name="id" value="{{ ($order->getId()) ?? $order->getId() }}">
    <div class="row">
        <div class="col">
            <label for="customer_name">{{ __('Customer') }}</label>
            <input id="customer_name" required="required" class="form-control form-control-lg" value="{{ $order->customer?->displayName() }}">
            <input type="hidden" name="customer_id" id="customer_id" value="{{ $order->getCustomerId() ?: '' }}">
        </div>
        <div class="col-md-3">
            <label for="order_date">{{ __('Date') }}</label>
            <input type="date" name="order_date" id="order_date" required="required"
                   value="{{ old('order_date', ($order->order_date ?? now())->toDateString()) }}"
                   class="form-control form-control-lg @error('order_date') is-invalid @enderror">
            @error('order_date')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-3">
            @include('components.currency', ['currency' => old('currency', $order->currency ?: Auth::user()->company->currency), 'required' => true, 'class' => 'form-select-lg'])
            @error('currency')
                <div class="text-danger small">{{ $message }}</div>
            @enderror
            @if($order->items->isNotEmpty())
                <small class="form-text text-muted">{{ __('Changing the currency does not convert the prices already added.') }}</small>
            @endif
        </div>
        @if($branches->isNotEmpty())
        <div class="col-md-4">
            <label for="branch_id">{{ __('Branch') }}</label>
            @php($selectedBranchId = old('branch_id', $order->branch_id ?? Auth::user()->currentBranch()?->id))
            <select name="branch_id" id="branch_id" class="form-select form-select-lg @error('branch_id') is-invalid @enderror">
                @if($order->branch?->trashed())
                    <option value="" @selected($selectedBranchId === '' || $selectedBranchId == $order->branch_id)>{{ $order->branch->code }} - {{ $order->branch->name }}</option>
                @endif
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($selectedBranchId == $branch->id)>{{ $branch->code }} - {{ $branch->name }}</option>
                @endforeach
            </select>
            @error('branch_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        @endif

    </div>
    <div class="row">
        <div class="col">
            <label for="product_name">{{ __('Product') }}</label>
            <input id="product_name" class="form-control form-control-lg">
            <input type="hidden" name="product_id" id="product_id">
            <input type="hidden" id="product_tax" value="0">
        </div>
        <div class="col">
            <label for="quantity">{{ __('Quantity')}}</label>
            <input type="number" name="quantity" id="quantity" placeholder="{{ __('Quantity') }}" min="1" step="1" class="form-control form-control-lg">
        </div>
        <div class="col">
            <label for="price">{{ __('Price')}}</label>
            <input type="number" name="price" id="price" placeholder="{{ __('Price') }}" min="0" step="0.01" class="form-control form-control-lg">
        </div>
        <div class="col">
            <label for="discount">{{ __('Discount') }}</label>
            <input type="number" name="discount" id="discount" value="0" min="0" step="0.01" class="form-control form-control-lg">
        </div>
        <div class="col">
            <button type="button" name="btn-add-product" id="btn-add-product" onclick="Order.addItem()" class="btn btn-primary btn-lg btn-primary-outlined mt-4">
                <i class="las la-plus"></i>
            </button>
        </div>
    </div>
    <div class="row">
        <div class="col mt-2">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover">
                <thead>
                    <tr>
                        <th scope="col" width="50%">{{ __('Product') }}</th>
                        <th scope="col">{{ __('Price') }}</th>
                        <th scope="col">{{ __('Tax') }}</th>
                        <th scope="col">{{ __('Quantity') }}</th>
                        <th scope="col">{{ __('Discount') }}</th>
                        <th scope="col">{{ __('Subtotal') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody id="order-items">
                @if($order->items()->count() == 0)
                <tr id="row-no-data">
                    <td colspan="7">{{ __('No items') }}</td>
                </tr>
                @else
                    @foreach($order->items as $i => $item)
                    @php($productName = $item->product?->name ?? '')
                    <tr data-tax="{{ $item->tax }}">
                        <td>
                            <input type="hidden" name="items[{{ $i }}][product_id]" value="{{ $item->product_id }}">
                            {{ $productName }}
                        </td>
                        <td>
                            <input type="number" name="items[{{ $i }}][price]" value="{{ $item->unit_price }}" aria-label="{{ trim(__('Price').' '.$productName) }}" step="0.001" min="0" class="form-control form-control-sm" oninput="Order.recalculateRow(this)">
                        </td>
                        <td>
                            <input type="hidden" name="items[{{ $i }}][tax]" value="{{ $item->tax }}">
                            <span class="tax-display">{{ number_format($item->getTaxAmount(), 2) }} ({{ $item->tax }}%)</span>
                        </td>
                        <td>
                            <input type="number" name="items[{{ $i }}][quantity]" value="{{ $item->quantity }}" aria-label="{{ trim(__('Quantity').' '.$productName) }}" step="1" min="1" class="form-control form-control-sm" oninput="Order.recalculateRow(this)">
                        </td>
                        <td>
                            <input type="number" name="items[{{ $i }}][discount]" value="{{ $item->discount }}" aria-label="{{ trim(__('Discount').' '.$productName) }}" step="0.01" min="0" class="form-control form-control-sm" oninput="Order.recalculateRow(this)">
                        </td>
                        <td class="item-subtotal">{{ number_format($item->getSubtotal(), 2, '.', '') }}</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-danger" onclick="Order.removeRow(this)">
                                <i class="las la-trash"></i>
                            </button>
                        </td>
                    </tr>
                    @endforeach
                @endif
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4">&nbsp;</td>
                        <th scope="row" class="text-right">{{ __('Taxes') }}</th>
                        <td class="fw-bold">{{ number_format($order->getTax(), 2, '.', '') }}</td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="4">&nbsp;</td>
                        <th scope="row" class="text-right">{{ __('Total') }}</th>
                        <td>
                            <input type="number" name="total" id="total" value="{{ $order->getTotal() }}" aria-label="{{ __('Total') }}" readonly="readonly" step="0.01" class="form-control form-control-lg" style="max-width: 200px">
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
                </table>
            </div>
        </div>
    </div>
    <div>
        <a href="{{ url('/order')}}" class="btn btn-lg btn-outline-secondary">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-lg btn-primary">{{ __('Save') }}</button>
    </div>
    </form>
    </div>
</div><!--./card-->

<template id="product-row">
<tr>
    <td></td>
    <td></td>
    <td></td>
    <td></td>
    <td></td>
    <td></td>
    <td><button type="button" class="btn btn-sm btn-danger" onclick="Order.removeRow(this)"><i class="las la-trash"></i></button></td>
</tr>
</template>

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jquery-ui@1.14.2/dist/themes/base/jquery-ui.min.css" integrity="sha384-U+0bB1oWRPqiRvCXEOkzg9QYIFdnYIg3x1AUPHhQXiKJsWa9jYCmZ6aXn4+FPqw6" crossorigin="anonymous">
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/jquery-ui@1.14.2/dist/jquery-ui.min.js" integrity="sha384-tBcEcHGtNy7/Mx08+YxuvQ6v6s0N2jgehtFiT+bLtGwTj/txXtB/L5GqXfggm5sS" crossorigin="anonymous"></script>
    <script>
        $('#customer_name').autocomplete({
            source: "{{ url('customer') }}",
            minLength: 2,
            select: function( event, ui ) {
                document.getElementById('customer_id').value = ui.item.id;
            },
            search: function(){
                document.getElementById('customer_id').removeAttribute('value');
            }
        });

        $('#product_name').autocomplete({
            source: function (request, response) {
                $.getJSON("{{ url('product') }}", { term: request.term, currency: document.getElementById('currency').value }, response);
            },
            minLength: 2,
            select: function( event, ui ) {
                document.getElementById('product_id').value = ui.item.id;
                document.getElementById('price').value = ui.item.price ?? '';
                document.getElementById('product_tax').value = ui.item.tax ?? 0;
            },
            search: function(){
                document.getElementById('product_id').removeAttribute('value');
                document.getElementById('price').value = '';
                document.getElementById('product_tax').value = 0;
            }
        });
    </script>
    <script src="{{ asset('/asset/js/Order.js') }}?v={{ config('app.version') }}"></script>
    <script>
        Order.items = new Array({{ $order->items->count() }});
        Order.total = {{ $order->getTotal() }};
    </script>
@endpush

@endsection
