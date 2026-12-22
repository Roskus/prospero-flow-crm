@extends('layouts.app')

@php($formatIn = fn ($amount) => \App\Helpers\CurrencyHelper::formatIn((string) $amount, $purchase->currency))

@section('content')
@include('layouts.partials._header', ['title' => __('Supplier invoice').' '.$invoice->supplier_invoice_number])

@error('invoice')
    <div class="alert alert-danger">{{ $message }}</div>
@enderror

<div class="card mb-3">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <div class="text-muted small">{{ __('Supplier') }}</div>
                <div class="fw-semibold">{{ $purchase->supplier?->name }}</div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">{{ __('Purchase order') }}</div>
                <a href="{{ route('purchase.show', $purchase->id) }}">{{ $purchase->reference ?: '#'.$purchase->id }}</a>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">{{ __('Issue date') }}</div>
                <div>{{ $invoice->issue_date->format('d/m/Y') }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">{{ __('Due date') }}</div>
                <div>{{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">{{ __('Status') }}</div>
                <span class="badge bg-{{ $invoice->getStatusBadgeClass() }}">{{ __($invoice->getStatusLabel()) }}</span>
                @if($invoice->isOverdue())
                    <span class="badge bg-danger">{{ __('Overdue') }}</span>
                @endif
            </div>
            @if($invoice->attachment)
            <div class="col-md-6">
                <div class="text-muted small">{{ __('Invoice file') }}</div>
                <a href="{{ route('purchase.invoice.attachment', $invoice->id) }}" target="_blank" rel="noopener"><i class="las la-paperclip"></i> {{ __('Download') }}</a>
            </div>
            @endif
            @if($invoice->stock_applied)
            <div class="col-md-6">
                <span class="badge bg-info text-dark"><i class="las la-boxes"></i> {{ __('Added to stock') }}</span>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-bordered">
                <thead>
                <tr>
                    <th scope="col">{{ __('Description') }}</th>
                    <th scope="col" class="text-end">{{ __('Quantity') }}</th>
                    <th scope="col" class="text-end">{{ __('Unit cost') }}</th>
                    <th scope="col" class="text-end">{{ __('Discount') }}</th>
                    <th scope="col" class="text-end">{{ __('Subtotal') }}</th>
                    <th scope="col" class="text-end">{{ __('Tax') }}</th>
                    <th scope="col" class="text-end">{{ __('Taxes') }}</th>
                    <th scope="col" class="text-end">{{ __('Total') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($invoice->items as $item)
                    <tr>
                        <td>
                            @if($item->product_id)<i class="las la-box text-muted" title="{{ __('Product') }}"></i>@endif
                            {{ $item->description }}
                        </td>
                        <td class="text-end">{{ (float) $item->quantity }}</td>
                        <td class="text-end text-nowrap">{{ $formatIn($item->unit_cost) }}</td>
                        <td class="text-end">{{ (float) $item->discount }}%</td>
                        <td class="text-end text-nowrap">{{ $formatIn($item->subtotal) }}</td>
                        <td class="text-end">{{ (float) $item->tax }}%</td>
                        <td class="text-end text-nowrap">{{ $formatIn($item->tax_amount) }}</td>
                        <td class="text-end text-nowrap">{{ $formatIn($item->total) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr>
                    <th scope="row" colspan="7" class="text-end">{{ __('Subtotal (without taxes)') }}</th>
                    <td class="text-end fw-bold text-nowrap">{{ $formatIn($invoice->subtotal) }}</td>
                </tr>
                <tr>
                    <th scope="row" colspan="7" class="text-end">{{ __('Taxes') }}</th>
                    <td class="text-end fw-bold text-nowrap">{{ $formatIn($invoice->tax) }}</td>
                </tr>
                <tr>
                    <th scope="row" colspan="7" class="text-end">{{ __('Total') }}</th>
                    <td class="text-end fw-bold text-nowrap" id="invoice-total">{{ $formatIn($invoice->total) }}</td>
                </tr>
                @unless($invoice->isDraft() || $invoice->isCancelled())
                <tr>
                    <th scope="row" colspan="7" class="text-end">{{ __('Balance') }}</th>
                    <td class="text-end fw-bold text-nowrap">{{ $formatIn($invoice->balance()) }}</td>
                </tr>
                @endunless
                </tfoot>
            </table>
        </div>
        @if(strtoupper($purchase->currency) !== $companyCurrency)
            <p class="text-end text-muted mb-0">
                {{ __('Equivalent') }}: {{ \App\Helpers\CurrencyHelper::formatIn($invoice->totalInCompanyCurrency(), $companyCurrency) }}
                (1 {{ strtoupper($purchase->currency) }} = {{ number_format((float) $invoice->exchange_rate, 2) }} {{ $companyCurrency }})
            </p>
        @endif
    </div>
</div>

<section class="card mb-3" id="payments">
    <h2 class="card-header bg-transparent h5 fw-semibold mb-0">
        <i class="las la-money-bill-wave"></i> {{ __('Supplier payments') }}
    </h2>
    <div class="card-body">
        @if($payments->isEmpty())
            <p class="text-muted mb-0">{{ __('No supplier payments yet') }}</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                    <tr>
                        <th scope="col">{{ __('Payment date') }}</th>
                        <th scope="col">{{ __('Payment method') }}</th>
                        <th scope="col">{{ __('Account') }}</th>
                        <th scope="col">{{ __('Reference') }}</th>
                        <th scope="col" class="text-end">{{ __('Payment amount') }}</th>
                        <th scope="col" class="text-end">{{ __('Settled') }}</th>
                        @can('delete transaction')<th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>@endcan
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($payments as $payment)
                        <tr>
                            <td class="text-nowrap">{{ $payment->payment_date?->format('d/m/Y') }}</td>
                            <td>{{ __(\App\Models\Transaction::PAYMENT_METHODS[$payment->payment_method] ?? '—') }}</td>
                            <td>{{ $payment->bankAccount?->account_name }}</td>
                            <td>{{ $payment->reference }}</td>
                            <td class="text-end text-nowrap">{{ \App\Helpers\CurrencyHelper::formatIn((string) $payment->amount, (string) $payment->currency) }}</td>
                            <td class="text-end text-nowrap">{{ $formatIn($payment->pivot->amount) }}</td>
                            @can('delete transaction')
                            <td class="text-end">
                                <form method="POST" action="{{ route('purchase.payment.delete', ['id' => $payment->id, 'invoice' => $invoice->id]) }}" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Delete supplier payment') }}"
                                            onclick="return confirm(@js(__('Deleting this payment also reopens the other invoices it paid. Continue?')))">
                                        <i class="las la-trash"></i>
                                    </button>
                                </form>
                            </td>
                            @endcan
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>

<div class="mt-2 text-center">
    <a href="{{ route('purchase.show', $purchase->id) }}" class="btn btn-lg btn-outline-secondary">{{ __('Back') }}</a>
    @can('pay purchase')
        @if($invoice->isOpen())
            <a href="{{ route('purchase.payment.create', ['supplier' => $purchase->supplier_id, 'invoice' => $invoice->id]) }}" class="btn btn-lg btn-success">
                <i class="las la-money-bill-wave"></i> {{ __('Register supplier payment') }}
            </a>
        @endif
    @endcan
    @if($invoice->isDraft())
        @can('update purchase')
            <a href="{{ route('purchase.invoice.edit', $invoice->id) }}" class="btn btn-lg btn-outline-primary"><i class="las la-edit"></i> {{ __('Edit') }}</a>
            <form method="POST" action="{{ route('purchase.invoice.confirm', $invoice->id) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-lg btn-primary"><i class="las la-check"></i> {{ __('Confirm') }}</button>
            </form>
        @endcan
        @can('delete purchase')
            <form method="POST" action="{{ route('purchase.invoice.delete', $invoice->id) }}" class="d-inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-lg btn-outline-danger" onclick="return confirm(@js(__('Are you sure you want to delete this invoice?')))">
                    <i class="las la-trash"></i> {{ __('Delete') }}
                </button>
            </form>
        @endcan
    @elseif(! $invoice->isCancelled() && $payments->isEmpty())
        @can('delete purchase')
            <form method="POST" action="{{ route('purchase.invoice.cancel', $invoice->id) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-lg btn-outline-danger" onclick="return confirm(@js(__('Are you sure you want to cancel the invoice :number?', ['number' => $invoice->supplier_invoice_number])))">
                    <i class="las la-ban"></i> {{ __('Cancel invoice') }}
                </button>
            </form>
        @endcan
    @endif
</div>
@endsection
