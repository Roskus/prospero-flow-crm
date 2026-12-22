@extends('layouts.app')

@php
    $rows = old('items', $invoice->exists
        ? $invoice->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'description' => $item->description,
            'quantity' => (float) $item->quantity,
            'unit_cost' => (float) $item->unit_cost,
            'discount' => (float) $item->discount,
            'tax' => (float) $item->tax,
        ])->all()
        : [['product_id' => null, 'description' => '', 'quantity' => 1, 'unit_cost' => '', 'discount' => 0, 'tax' => 0]]);
    $isForeignCurrency = strtoupper($purchase->currency) !== $companyCurrency;
@endphp

@section('content')
@include('layouts.partials._header', ['title' => ($invoice->exists ? __('Supplier invoice').' '.$invoice->supplier_invoice_number : __('New supplier invoice')).' · '.($purchase->reference ?: '#'.$purchase->id)])

<div class="card">
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" id="purchase-invoice-form"
              action="{{ $invoice->exists ? route('purchase.invoice.update', $invoice->id) : route('purchase.invoice.save', $purchase->id) }}">
            @csrf
            @foreach(['purchase', 'invoice', 'items'] as $generalError)
                @error($generalError)
                    <div class="alert alert-danger">{{ $message }}</div>
                @enderror
            @endforeach
            <p class="text-muted">{{ __('Supplier') }}: <strong>{{ $purchase->supplier?->name }}</strong> · {{ __('Currency') }}: <strong>{{ strtoupper($purchase->currency) }}</strong></p>
            <div class="row g-3">
                <div class="col-md-3">
                    <label for="supplier_invoice_number">{{ __('Supplier invoice number') }} <span class="text-danger">*</span></label>
                    <input type="text" name="supplier_invoice_number" id="supplier_invoice_number" required maxlength="50"
                           value="{{ old('supplier_invoice_number', $invoice->supplier_invoice_number) }}"
                           class="form-control @error('supplier_invoice_number') is-invalid @enderror">
                    @error('supplier_invoice_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-2">
                    <label for="issue_date">{{ __('Issue date') }} <span class="text-danger">*</span></label>
                    <input type="date" name="issue_date" id="issue_date" required
                           value="{{ old('issue_date', $invoice->issue_date?->toDateString()) }}"
                           class="form-control @error('issue_date') is-invalid @enderror">
                    @error('issue_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-2">
                    <label for="due_date">{{ __('Due date') }}</label>
                    <input type="date" name="due_date" id="due_date"
                           value="{{ old('due_date', $invoice->due_date?->toDateString()) }}"
                           class="form-control @error('due_date') is-invalid @enderror">
                    @error('due_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @if($isForeignCurrency)
                <div class="col-md-2">
                    <label for="exchange_rate">{{ __('Exchange rate') }}</label>
                    <input type="number" name="exchange_rate" id="exchange_rate" step="0.000001" min="0.000001"
                           value="{{ old('exchange_rate', $invoice->exists ? $invoice->exchange_rate : null) }}" placeholder="{{ __('Current rate') }}"
                           class="form-control @error('exchange_rate') is-invalid @enderror">
                    <small class="form-text text-muted">1 {{ strtoupper($purchase->currency) }} = ? {{ $companyCurrency }}</small>
                    @error('exchange_rate') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @endif
                <div class="col-md-3">
                    <label for="attachment">{{ __('Invoice file (PDF or image)') }}</label>
                    <input type="file" name="attachment" id="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"
                           class="form-control @error('attachment') is-invalid @enderror">
                    @error('attachment') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    @if($invoice->attachment)
                        <small><a href="{{ route('purchase.invoice.attachment', $invoice->id) }}" target="_blank" rel="noopener"><i class="las la-paperclip"></i> {{ __('Current file') }}</a></small>
                    @endif
                </div>
            </div>

            <div class="table-responsive mt-3">
                <table class="table table-bordered align-middle" id="purchase-items">
                    <thead>
                    <tr>
                        <th scope="col" style="width: 40%">{{ __('Product or description') }}</th>
                        <th scope="col">{{ __('Quantity') }}</th>
                        <th scope="col">{{ __('Unit cost') }}</th>
                        <th scope="col">{{ __('Discount') }} %</th>
                        <th scope="col">{{ __('Tax') }} %</th>
                        <th scope="col" class="text-end">{{ __('Total') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($rows as $i => $row)
                        @include('purchase.invoice.partial._line', ['index' => $i, 'row' => $row])
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <td colspan="5">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add-line"><i class="las la-plus"></i> {{ __('Add line') }}</button>
                        </td>
                        <td class="text-end fw-bold" id="invoice-total">0.00</td>
                        <td></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
            <small class="text-muted">{{ __('Choose a product to update its stock and cost, or write a description for lines such as shipping or service fees.') }}</small>

            <div class="mt-3">
                <a href="{{ $invoice->exists ? route('purchase.invoice.show', $invoice->id) : route('purchase.show', $purchase->id) }}" class="btn btn-lg btn-outline-secondary">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-lg btn-primary">{{ __('Save as draft') }}</button>
                @can('update purchase')
                    <button type="submit" name="confirm" value="1" class="btn btn-lg btn-success">{{ __('Save and confirm') }}</button>
                @endcan
            </div>
        </form>
    </div>
</div>

<template id="purchase-line-template">
    @include('purchase.invoice.partial._line', ['index' => '__INDEX__', 'row' => ['product_id' => null, 'description' => '', 'quantity' => 1, 'unit_cost' => '', 'discount' => 0, 'tax' => 0]])
</template>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jquery-ui@1.14.2/dist/themes/base/jquery-ui.min.css" integrity="sha384-U+0bB1oWRPqiRvCXEOkzg9QYIFdnYIg3x1AUPHhQXiKJsWa9jYCmZ6aXn4+FPqw6" crossorigin="anonymous">
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/jquery-ui@1.14.2/dist/jquery-ui.min.js" integrity="sha384-tBcEcHGtNy7/Mx08+YxuvQ6v6s0N2jgehtFiT+bLtGwTj/txXtB/L5GqXfggm5sS" crossorigin="anonymous"></script>
    <script>
        (function () {
            const table = document.getElementById('purchase-items');
            const body = table.querySelector('tbody');
            const template = document.getElementById('purchase-line-template');
            const currency = @js(strtoupper($purchase->currency));
            let nextIndex = {{ count($rows) }};

            /**
             * Amounts are computed as the server does: exact decimals as scaled integers, truncated to the scale the
             * server stores (quantity 3, cost 5, percentages 2 decimals) and rounded half away from zero to cents.
             */
            function scaled(input, decimals) {
                const match = String(input?.value ?? '').trim().match(/^(\d*)(?:\.(\d*))?$/);
                if (!match) {
                    return 0n;
                }
                return BigInt((match[1] || '0') + (match[2] || '').padEnd(decimals, '0').slice(0, decimals));
            }

            function divideRounded(value, divisor) {
                const quotient = value / divisor;
                return (value % divisor) * 2n >= divisor ? quotient + 1n : quotient;
            }

            function cents(value) {
                const text = value.toString().padStart(3, '0');
                return text.slice(0, -2) + '.' + text.slice(-2);
            }

            function recalculate() {
                let total = 0n;
                body.querySelectorAll('tr.purchase-line').forEach((row) => {
                    const gross = scaled(row.querySelector('.line-quantity'), 3) * scaled(row.querySelector('.line-cost'), 5);
                    const subtotal = divideRounded(gross * (10000n - scaled(row.querySelector('.line-discount'), 2)), 10n ** 10n);
                    const lineTotal = subtotal + divideRounded(subtotal * scaled(row.querySelector('.line-tax'), 2), 10000n);
                    row.querySelector('.line-total').textContent = cents(lineTotal);
                    total += lineTotal;
                });
                document.getElementById('invoice-total').textContent = currency + ' ' + cents(total);
            }

            function bindAutocomplete(row) {
                const description = row.querySelector('.line-description');
                const productId = row.querySelector('.line-product');
                $(description).autocomplete({
                    source: @js(route('purchase.product.search')),
                    minLength: 2,
                    select: function (event, ui) {
                        productId.value = ui.item.id;
                        description.value = ui.item.value;
                        const cost = row.querySelector('.line-cost');
                        if (cost.value === '' && ui.item.currency === currency) {
                            cost.value = ui.item.cost ?? '';
                        }
                        row.querySelector('.line-tax').value = ui.item.tax ?? 0;
                        row.querySelector('.line-product-badge').classList.remove('d-none');
                        recalculate();
                        return false;
                    },
                });
                description.addEventListener('input', () => {
                    productId.value = '';
                    row.querySelector('.line-product-badge').classList.add('d-none');
                });
            }

            document.getElementById('add-line').addEventListener('click', () => {
                const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
                body.insertAdjacentHTML('beforeend', html);
                bindAutocomplete(body.lastElementChild);
                body.lastElementChild.querySelector('.line-description').focus();
            });

            body.addEventListener('input', recalculate);
            body.addEventListener('click', (event) => {
                const button = event.target.closest('.remove-line');
                if (button && body.querySelectorAll('tr.purchase-line').length > 1) {
                    button.closest('tr').remove();
                    recalculate();
                }
            });

            body.querySelectorAll('tr.purchase-line').forEach(bindAutocomplete);
            recalculate();
        })();
    </script>
@endpush
