@extends('layouts.app')

@section('content')
    @include('layouts.partials._header', ['title' => __('Supplier invoices')])
    @include('layouts.partials._errors')

    @if(session('success'))
        <div class="alert alert-success mt-3">{{ session('success') }}</div>
    @endif
    @if(session('skipped'))
        <div class="alert alert-warning">
            {{ __('Already uploaded, skipped') }}: {{ implode(', ', session('skipped')) }}
        </div>
    @endif

    @can('create transaction')
    <form method="POST" action="{{ url('/supplier/purchase/upload') }}" enctype="multipart/form-data" class="card mb-3">
        @csrf
        <div class="card-body row g-2 align-items-end">
            <div class="col-12 col-md-8">
                <label for="files" class="form-label">{{ __('Invoices') }} (PDF, XML Facturae/UBL, JPG, PNG)</label>
                <input type="file" name="files[]" id="files" multiple required accept=".pdf,.xml,.jpg,.jpeg,.png" class="form-control">
            </div>
            <div class="col-12 col-md-4">
                <button type="submit" class="btn btn-primary"><i class="las la-upload"></i> {{ __('Upload') }}</button>
            </div>
        </div>
    </form>
    @endcan

    <div class="mb-3 d-flex flex-wrap gap-1">
        <a href="{{ url('/supplier/purchase') }}" class="btn btn-sm {{ $status ? 'btn-outline-secondary' : 'btn-secondary' }}">{{ __('All') }}</a>
        @foreach(\App\Enums\SupplierInvoiceStatus::cases() as $case)
            <a href="{{ url('/supplier/purchase?status='.$case->value) }}" class="btn btn-sm {{ $status === $case ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $case->label() }}</a>
        @endforeach
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover mb-0">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('File') }}</th>
                            <th scope="col">{{ __('Supplier') }}</th>
                            <th scope="col">{{ __('VAT') }}</th>
                            <th scope="col">{{ __('Number') }}</th>
                            <th scope="col">{{ __('Issue date') }}</th>
                            <th scope="col" class="text-end">{{ __('Total') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoices as $invoice)
                            <tr>
                                <td>
                                    <a href="{{ url('/supplier/purchase/file/'.$invoice->id) }}" target="_blank">{{ $invoice->original_name }}</a>
                                    <div class="small text-muted">{{ $invoice->created_at->format('d/m/Y H:i') }}</div>
                                </td>
                                <td>
                                    {{ $invoice->supplier?->name ?? $invoice->supplier_name }}
                                    @if(! $invoice->supplier_id && $invoice->supplier_vat)
                                        <span class="badge text-bg-light border">{{ __('New') }}</span>
                                    @endif
                                </td>
                                <td>{{ $invoice->supplier_vat }}</td>
                                <td>{{ $invoice->invoice_number }}</td>
                                <td>{{ $invoice->issue_date?->format('d/m/Y') }}</td>
                                <td class="text-end">{{ $invoice->total !== null ? number_format((float) $invoice->total, 2, ',', '.').' '.$invoice->currency : '' }}</td>
                                <td>
                                    <span class="badge {{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span>
                                    @if($invoice->error)
                                        <div class="small text-muted">{{ $invoice->error }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if($invoice->status->isOpen())
                                        <a href="{{ url('/supplier/purchase/update/'.$invoice->id) }}" class="btn btn-sm btn-primary">
                                            <i class="las la-check"></i> {{ __('Review') }}
                                        </a>
                                    @elseif($invoice->transaction_id)
                                        <a href="{{ url('/transaction/edit/'.$invoice->transaction_id) }}" class="btn btn-sm btn-outline-success">
                                            <i class="las la-coins"></i> {{ __('Expense') }}
                                        </a>
                                    @endif
                                    @if($invoice->status !== \App\Enums\SupplierInvoiceStatus::Validated)
                                        <form method="POST" action="{{ url('/supplier/purchase/delete/'.$invoice->id) }}" class="d-inline"
                                              onsubmit="return confirm('{{ __('Are you sure?') }}')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Delete') }}"><i class="las la-trash"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted">{{ __('No invoices') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="mt-3">{{ $invoices->links() }}</div>
@endsection
