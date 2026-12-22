@extends('layouts.app')

@section('content')
@include('layouts.partials._header', ['title' => __('Register supplier payment').' · '.$supplier->name])

<div class="card">
    <div class="card-body">
        @if($invoicesByOrder->isEmpty())
            <p class="text-muted mb-0">{{ __('The supplier has no invoices pending payment') }}</p>
        @else
        <form method="post" action="{{ route('purchase.payment.save', $supplier->id) }}" enctype="multipart/form-data" id="purchase-payment-form">
            @csrf
            @foreach(['invoices', 'purchase', 'invoice'] as $generalError)
                @error($generalError)
                    <div class="alert alert-danger">{{ $message }}</div>
                @enderror
            @endforeach

            <div class="table-responsive">
                <table class="table table-sm align-middle" id="payment-invoices">
                    <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">{{ __('Pay') }}</span></th>
                        <th scope="col">{{ __('Invoice') }}</th>
                        <th scope="col">{{ __('Due date') }}</th>
                        <th scope="col" class="text-end">{{ __('Total') }}</th>
                        <th scope="col" class="text-end">{{ __('Balance') }}</th>
                        <th scope="col" style="width: 180px">{{ __('Amount to pay') }}</th>
                    </tr>
                    </thead>
                    @php($row = 0)
                    @foreach($invoicesByOrder as $orderInvoices)
                        @php($order = $orderInvoices->first()->purchase)
                        <tbody>
                        <tr class="table-light">
                            <th scope="rowgroup" colspan="6">
                                {{ __('Purchase order') }} <a href="{{ route('purchase.show', $order->id) }}">{{ $order->reference ?: '#'.$order->id }}</a>
                                <span class="text-muted">· {{ $order->order_date->format('d/m/Y') }} · {{ strtoupper($order->currency) }}</span>
                            </th>
                        </tr>
                        @foreach($orderInvoices as $invoice)
                            @php($checked = in_array($invoice->id, old('invoices') ? collect(old('invoices'))->pluck('id')->map(fn ($id) => (int) $id)->all() : $preselected, true))
                            <tr data-currency="{{ strtoupper($order->currency) }}">
                                <td>
                                    <input type="checkbox" name="invoices[{{ $row }}][id]" value="{{ $invoice->id }}" id="pay_{{ $invoice->id }}" class="form-check-input pay-invoice" @checked($checked)>
                                </td>
                                <td>
                                    <label for="pay_{{ $invoice->id }}">{{ $invoice->supplier_invoice_number }}</label>
                                    @if($invoice->isOverdue())
                                        <span class="badge bg-danger">{{ __('Overdue') }}</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</td>
                                <td class="text-end text-nowrap">{{ \App\Helpers\CurrencyHelper::formatIn((string) $invoice->total, $order->currency) }}</td>
                                <td class="text-end text-nowrap">{{ \App\Helpers\CurrencyHelper::formatIn($invoice->balance(), $order->currency) }}</td>
                                <td>
                                    <input type="number" name="invoices[{{ $row }}][amount]" step="0.01" min="0.01" max="{{ $invoice->balance() }}"
                                           value="{{ old('invoices.'.$row.'.amount', $invoice->balance()) }}"
                                           aria-label="{{ __('Amount to pay') }} {{ $invoice->supplier_invoice_number }}"
                                           class="form-control form-control-sm pay-amount @error('invoices.'.$row.'.amount') is-invalid @enderror">
                                    @error('invoices.'.$row.'.amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </td>
                            </tr>
                            @php($row++)
                        @endforeach
                        </tbody>
                    @endforeach
                    <tfoot>
                    <tr>
                        <th scope="row" colspan="5" class="text-end">{{ __('Total to settle') }}</th>
                        <td class="fw-bold" id="payment-total">0.00</td>
                    </tr>
                    </tfoot>
                </table>
            </div>

            <div class="row g-2 mt-1">
                <div class="col-12 col-md-3">
                    <label for="payment_method">{{ __('Payment method') }} <span class="text-danger">*</span></label>
                    <select name="payment_method" id="payment_method" class="form-select @error('payment_method') is-invalid @enderror">
                        @foreach(\App\Models\Transaction::PAYMENT_METHODS as $method => $label)
                            <option value="{{ $method }}" @selected(old('payment_method', \App\Models\Transaction::METHOD_TRANSFER) === $method)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                    @error('payment_method') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-3">
                    <label for="bank_account_id">{{ __('Account') }}</label>
                    <select name="bank_account_id" id="bank_account_id" class="form-select @error('bank_account_id') is-invalid @enderror">
                        <option value="">—</option>
                        @foreach($accounts as $account)
                            <option value="{{ $account->id }}" @selected((int) old('bank_account_id') === $account->id)>{{ $account->account_name }} ({{ strtoupper((string) $account->currency) }})</option>
                        @endforeach
                    </select>
                    @error('bank_account_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-2">
                    <label for="currency">{{ __('Currency') }}</label>
                    <select name="currency" id="currency" class="form-select @error('currency') is-invalid @enderror">
                        @foreach($currencies as $currencyOption)
                            <option value="{{ strtoupper($currencyOption->id) }}" @selected(strtoupper($currencyOption->id) === strtoupper((string) old('currency', $currency)))>{{ strtoupper($currencyOption->id) }}</option>
                        @endforeach
                    </select>
                    @error('currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-2">
                    <label for="exchange_rate">{{ __('Exchange rate') }}</label>
                    <input type="number" name="exchange_rate" id="exchange_rate" step="0.000001" min="0.000001"
                           value="{{ old('exchange_rate') }}" placeholder="{{ __('Current rate') }}"
                           class="form-control @error('exchange_rate') is-invalid @enderror">
                    @error('exchange_rate') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-2">
                    <label for="payment_date">{{ __('Payment date') }}</label>
                    <input type="date" name="payment_date" id="payment_date" value="{{ old('payment_date', today()->toDateString()) }}"
                           class="form-control @error('payment_date') is-invalid @enderror">
                    @error('payment_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-3">
                    <label for="transaction_category_id">{{ __('Category') }}</label>
                    <select name="transaction_category_id" id="transaction_category_id" class="form-select @error('transaction_category_id') is-invalid @enderror">
                        <option value="">{{ __('Purchases') }}</option>
                        @foreach($categories as $category)
                            @continue($category->name === \App\Models\Transaction\Category::PURCHASES)
                            <option value="{{ $category->id }}" @selected((int) old('transaction_category_id') === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label for="reference">{{ __('Reference') }}</label>
                    <input type="text" name="reference" id="reference" maxlength="80" value="{{ old('reference') }}"
                           class="form-control @error('reference') is-invalid @enderror">
                    @error('reference') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-md-6">
                    <label for="attachment">{{ __('Receipt') }}</label>
                    <input type="file" name="attachment" id="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp"
                           class="form-control @error('attachment') is-invalid @enderror">
                    @error('attachment') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
            <small class="text-muted d-block mt-2">{{ __('The payment amount is the sum of the amounts to pay, converted to the payment currency.') }}</small>

            <div class="mt-3">
                <a href="{{ url()->previous() }}" class="btn btn-lg btn-outline-secondary">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-lg btn-success"><i class="las la-check"></i> {{ __('Register supplier payment') }}</button>
            </div>
        </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
    <script>
        (function () {
            const table = document.getElementById('payment-invoices');
            if (!table) {
                return;
            }

            function cents(value) {
                return Math.round((parseFloat(value || '0') || 0) * 100);
            }

            function refresh() {
                const totals = {};
                table.querySelectorAll('tr[data-currency]').forEach((row) => {
                    const checked = row.querySelector('.pay-invoice').checked;
                    const amount = row.querySelector('.pay-amount');
                    amount.disabled = !checked;
                    if (checked) {
                        totals[row.dataset.currency] = (totals[row.dataset.currency] || 0) + cents(amount.value);
                    }
                });
                const parts = Object.entries(totals).map(([currency, total]) => currency + ' ' + (total / 100).toFixed(2));
                document.getElementById('payment-total').textContent = parts.length ? parts.join(' + ') : '0.00';
            }

            table.addEventListener('input', refresh);
            table.addEventListener('change', refresh);
            refresh();
        })();
    </script>
@endpush
