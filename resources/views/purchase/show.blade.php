@extends('layouts.app')

@php($formatIn = fn ($amount) => \App\Helpers\CurrencyHelper::formatIn((string) $amount, $purchase->currency))

@section('content')
@include('layouts.partials._header', ['title' => __('Purchase order').' '.($purchase->reference ?: '#'.$purchase->id)])

@error('purchase')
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
                <div class="text-muted small">{{ __('Supplier order reference') }}</div>
                <div class="fw-semibold">{{ $purchase->reference ?: '—' }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">{{ __('Order date') }}</div>
                <div>{{ $purchase->order_date->format('d/m/Y') }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">{{ __('Branch') }}</div>
                <div>{{ $purchase->branch?->name }}</div>
            </div>
            <div class="col-md-2">
                <div class="text-muted small">{{ __('Status') }}</div>
                <span class="badge bg-{{ $purchase->getStatusBadgeClass() }}">{{ __($purchase->getStatusLabel()) }}</span>
                @if($purchase->hasOverdueInvoice())
                    <span class="badge bg-danger">{{ __('Overdue') }}</span>
                @endif
            </div>
            @if($purchase->notes)
            <div class="col-12">
                <div class="text-muted small">{{ __('Notes') }}</div>
                <div>{!! nl2br(e($purchase->notes)) !!}</div>
            </div>
            @endif
        </div>
    </div>
</div>

<section class="card mb-3" id="invoices">
    <h2 class="card-header bg-transparent h5 fw-semibold mb-0 d-flex justify-content-between align-items-center">
        <span><i class="las la-file-invoice"></i> {{ __('Supplier invoices') }}</span>
        @can('create purchase')
            @unless($purchase->isCancelled())
                <a href="{{ route('purchase.invoice.create', $purchase->id) }}" class="btn btn-sm btn-primary"><i class="las la-plus"></i> {{ __('Add invoice') }}</a>
            @endunless
        @endcan
    </h2>
    <div class="card-body">
        @if($purchase->invoices->isEmpty())
            <p class="text-muted mb-0">{{ __('No invoices yet') }}</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                    <tr>
                        <th scope="col">{{ __('Number') }}</th>
                        <th scope="col">{{ __('Issue date') }}</th>
                        <th scope="col">{{ __('Due date') }}</th>
                        <th scope="col" class="text-end">{{ __('Total') }}</th>
                        <th scope="col" class="text-end">{{ __('Balance') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($purchase->invoices as $invoice)
                        <tr @class(['text-muted' => $invoice->isCancelled()])>
                            <td><a href="{{ route('purchase.invoice.show', $invoice->id) }}">{{ $invoice->supplier_invoice_number }}</a></td>
                            <td class="text-nowrap">{{ $invoice->issue_date->format('d/m/Y') }}</td>
                            <td class="text-nowrap">{{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="text-end text-nowrap">{{ $formatIn($invoice->total) }}</td>
                            <td class="text-end text-nowrap">{{ $invoice->isCancelled() || $invoice->isDraft() ? '—' : $formatIn($invoice->balance()) }}</td>
                            <td class="text-nowrap">
                                <span class="badge bg-{{ $invoice->getStatusBadgeClass() }}">{{ __($invoice->getStatusLabel()) }}</span>
                                @if($invoice->isOverdue())
                                    <span class="badge bg-danger">{{ __('Overdue') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <th scope="row" colspan="3" class="text-end">{{ __('Invoiced total') }}</th>
                        <td class="text-end fw-bold text-nowrap">{{ $formatIn($purchase->invoicedTotal()) }}</td>
                        <td class="text-end fw-bold text-nowrap">{{ $formatIn($purchase->balance()) }}</td>
                        <td></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        @endif

        @if($purchase->hasEstimate())
            <div class="row g-2 mt-2" id="estimate">
                <div class="col-md-3">
                    <div class="text-muted small">{{ __('Estimated goods amount') }}</div>
                    <div>{{ $purchase->estimated_goods_amount !== null ? $formatIn($purchase->estimated_goods_amount) : '—' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">{{ __('Estimated shipping amount') }}</div>
                    <div>{{ $purchase->estimated_shipping_amount !== null ? $formatIn($purchase->estimated_shipping_amount) : '—' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">{{ __('Estimated total') }}</div>
                    <div class="fw-semibold">{{ $formatIn($purchase->estimatedTotal()) }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">{{ __('Difference with the invoiced total') }}</div>
                    @php($difference = $purchase->estimateDifference())
                    <div @class(['fw-semibold', 'text-danger' => bccomp($difference, '0', 2) > 0, 'text-success' => bccomp($difference, '0', 2) < 0])>
                        {{ bccomp($difference, '0', 2) > 0 ? '+' : '' }}{{ $formatIn($difference) }}
                    </div>
                </div>
            </div>
        @endif

        @if($purchase->currency !== $companyCurrency && $purchase->activeInvoices()->isNotEmpty())
            <p class="text-end text-muted mt-2 mb-0">
                {{ __('Equivalent') }}: {{ \App\Helpers\CurrencyHelper::formatIn($purchase->activeInvoices()->reduce(fn (string $sum, $invoice) => bcadd($sum, $invoice->totalInCompanyCurrency(), 2), '0'), $companyCurrency) }}
            </p>
        @endif
    </div>
</section>

<div class="mt-2 text-center">
    <a href="{{ route('purchase.index') }}" class="btn btn-lg btn-outline-secondary">{{ __('Back') }}</a>
    @can('pay purchase')
        @if($purchase->invoices->contains(fn ($invoice) => $invoice->isOpen()))
            <a href="{{ route('purchase.payment.create', ['supplier' => $purchase->supplier_id, 'purchase' => $purchase->id]) }}" class="btn btn-lg btn-success">
                <i class="las la-money-bill-wave"></i> {{ __('Register supplier payment') }}
            </a>
        @endif
    @endcan
    @can('update purchase')
        @if($purchase->isOpen())
            <a href="{{ route('purchase.edit', $purchase->id) }}" class="btn btn-lg btn-outline-primary"><i class="las la-edit"></i> {{ __('Edit') }}</a>
        @endif
    @endcan
    @can('delete purchase')
        @if(! $purchase->hasConfirmedInvoices())
            @unless($purchase->isCancelled())
            <form method="POST" action="{{ route('purchase.cancel', $purchase->id) }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-lg btn-outline-danger" onclick="return confirm(@js(__('Are you sure you want to cancel this purchase order?')))">
                    <i class="las la-ban"></i> {{ __('Cancel purchase order') }}
                </button>
            </form>
            @endunless
            <form method="POST" action="{{ route('purchase.delete', $purchase->id) }}" class="d-inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-lg btn-outline-danger" onclick="return confirm(@js(__('Are you sure you want to delete this purchase order?')))">
                    <i class="las la-trash"></i> {{ __('Delete') }}
                </button>
            </form>
        @endif
    @endcan
</div>
@endsection
