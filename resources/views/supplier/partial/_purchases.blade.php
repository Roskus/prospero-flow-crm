{{--
    Latest purchase orders of the supplier on its page. Params: supplier (App\Models\Supplier), purchases (latest orders with invoices).
--}}
@php
    $hasOpenInvoices = $purchases->contains(fn ($purchase) => $purchase->invoices->contains(fn ($invoice) => $invoice->isOpen()));
@endphp
<section class="card mt-2 mb-5" id="supplier-purchases">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>{{ __('Purchases') }}</span>
        <span class="d-flex gap-2">
            @can('pay purchase')
                @if($hasOpenInvoices)
                    <a href="{{ route('purchase.payment.create', $supplier->id) }}" class="btn btn-success btn-sm"><i class="las la-money-bill-wave"></i> {{ __('Register supplier payment') }}</a>
                @endif
            @endcan
            @can('create purchase')
                <a href="{{ route('purchase.create', ['supplier_id' => $supplier->id]) }}" class="btn btn-primary btn-sm"><i class="las la-plus"></i> {{ __('New purchase order') }}</a>
            @endcan
            <a href="{{ route('purchase.index', ['supplier_id' => $supplier->id]) }}" class="btn btn-outline-secondary btn-sm">{{ __('See all') }}</a>
        </span>
    </div>
    <div class="card-body bg-white">
        @if($purchases->isEmpty())
            <p class="text-muted mb-0">{{ __('No purchases') }}</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                    <tr>
                        <th scope="col">{{ __('Reference') }}</th>
                        <th scope="col">{{ __('Order date') }}</th>
                        <th scope="col" class="text-end">{{ __('Total') }}</th>
                        <th scope="col" class="text-end">{{ __('Balance') }}</th>
                        <th scope="col">{{ __('Status') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($purchases as $purchase)
                        <tr>
                            <td><a href="{{ route('purchase.show', $purchase->id) }}">{{ $purchase->reference ?: '#'.$purchase->id }}</a></td>
                            <td class="text-nowrap">{{ $purchase->order_date->format('d/m/Y') }}</td>
                            <td class="text-end text-nowrap">{{ \App\Helpers\CurrencyHelper::formatIn($purchase->invoicedTotal(), $purchase->currency) }}</td>
                            <td class="text-end text-nowrap">{{ $purchase->isCancelled() ? '—' : \App\Helpers\CurrencyHelper::formatIn($purchase->balance(), $purchase->currency) }}</td>
                            <td class="text-nowrap">
                                <span class="badge bg-{{ $purchase->getStatusBadgeClass() }}">{{ __($purchase->getStatusLabel()) }}</span>
                                @if($purchase->hasOverdueInvoice())
                                    <span class="badge bg-danger">{{ __('Overdue') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
