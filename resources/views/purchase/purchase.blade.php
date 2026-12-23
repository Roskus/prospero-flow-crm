@extends('layouts.app')

@section('content')
@include('layouts.partials._header', ['title' => $purchase->exists ? __('Purchase order').' '.$purchase->reference : __('New purchase order')])

@php($requiresReference = (bool) Auth::user()->company->require_purchase_reference)

<div class="card">
    <div class="card-body">
        <form method="post" action="{{ $purchase->exists ? route('purchase.update', $purchase->id) : route('purchase.save') }}" id="purchase-form">
            @csrf
            @error('purchase')
                <div class="alert alert-danger">{{ $message }}</div>
            @enderror
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="supplier_id">{{ __('Supplier') }} <span class="text-danger">*</span></label>
                    <select name="supplier_id" id="supplier_id" required class="form-select @error('supplier_id') is-invalid @enderror" data-tom-select placeholder="{{ __('Search') }}...">
                        <option value=""></option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $purchase->supplier_id) === $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label for="reference">{{ __('Supplier order reference') }} @if($requiresReference)<span class="text-danger">*</span>@endif</label>
                    <input type="text" name="reference" id="reference" maxlength="50" @if($requiresReference) required @endif
                           value="{{ old('reference', $purchase->reference) }}"
                           class="form-control @error('reference') is-invalid @enderror">
                    @error('reference') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <small class="form-text text-muted">{{ __('The reference the supplier repeats on each of its invoices') }}</small>
                </div>
                <div class="col-md-2">
                    <label for="order_date">{{ __('Order date') }} <span class="text-danger">*</span></label>
                    <input type="date" name="order_date" id="order_date" required max="{{ today()->toDateString() }}"
                           value="{{ old('order_date', $purchase->order_date?->toDateString()) }}"
                           class="form-control @error('order_date') is-invalid @enderror">
                    @error('order_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    @include('components.currency', ['currency' => old('currency', $purchase->currency), 'required' => true, 'currencies' => $currencies])
                    @error('currency') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                @if($branches->isNotEmpty())
                <div class="col-md-4">
                    <label for="branch_id">{{ __('Branch') }}</label>
                    <select name="branch_id" id="branch_id" class="form-select @error('branch_id') is-invalid @enderror">
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) old('branch_id', $purchase->branch_id) === $branch->id)>{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                    @error('branch_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @endif
                <div class="col-md-4">
                    <label for="estimated_goods_amount">{{ __('Estimated goods amount') }}</label>
                    <input type="number" name="estimated_goods_amount" id="estimated_goods_amount" step="0.01" min="0"
                           value="{{ old('estimated_goods_amount', $purchase->estimated_goods_amount) }}"
                           class="form-control @error('estimated_goods_amount') is-invalid @enderror">
                    @error('estimated_goods_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label for="estimated_shipping_amount">{{ __('Estimated shipping amount') }}</label>
                    <input type="number" name="estimated_shipping_amount" id="estimated_shipping_amount" step="0.01" min="0"
                           value="{{ old('estimated_shipping_amount', $purchase->estimated_shipping_amount) }}"
                           class="form-control @error('estimated_shipping_amount') is-invalid @enderror">
                    @error('estimated_shipping_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label for="notes">{{ __('Notes') }}</label>
                    <textarea name="notes" id="notes" rows="3" maxlength="2000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $purchase->notes) }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
            <div class="mt-3">
                <a href="{{ $purchase->exists ? route('purchase.show', $purchase->id) : route('purchase.index') }}" class="btn btn-lg btn-outline-secondary">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-lg btn-primary">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
