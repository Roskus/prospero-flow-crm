<!DOCTYPE html>
<html lang="{{ config('app.locale') }}">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #333; margin: 10mm; }
        @include('pdf.fonts')
        table { width: 100%; border-collapse: collapse; }
        .layout-table td { vertical-align: top; padding: 4px 6px; }
        .company-name { font-size: 18px; font-weight: bold; margin-bottom: 4px; }
        .order-label { font-size: 20px; font-weight: bold; margin-top: 6px; }
        .info-label { font-weight: bold; }
        .items-table th { background: #f0f0f0; border: 1px solid #ccc; padding: 5px 7px; text-align: left; }
        .items-table td { border: 1px solid #ccc; padding: 5px 7px; vertical-align: top; }
        .items-table tfoot td { background: #f0f0f0; font-weight: bold; }
        .text-right { text-align: right; }
        .divider { border-top: 1px solid #ddd; margin: 10px 0; }
        .logo { max-width: 200px; max-height: 80px; }
        .barcode-cell { text-align: right; }
    </style>
</head>
<body>

@php
    $company  = Auth::user()->company;
    $symbol   = App\Helpers\CurrencyHelper::symbol();
    $logoPath = storage_path('app/public/company/'.Illuminate\Support\Str::slug($company->name, '_').'/'.$company->logo);

    $generator = new Picqer\Barcode\BarcodeGeneratorPNG();
    $barcodePng = base64_encode($generator->getBarcode($order->orderNumber(), $generator::TYPE_CODE_128, 2, 60));
@endphp

{{-- Header: logo/name + date/barcode --}}
<table class="layout-table">
    <tr>
        <td width="50%">
            @if(!empty($company->logo) && file_exists($logoPath))
                @php
                    $logoData = base64_encode(file_get_contents($logoPath));
                    $logoMime = mime_content_type($logoPath);
                @endphp
                <img src="data:{{ $logoMime }};base64,{{ $logoData }}" class="logo" alt="">
            @else
                <span class="company-name">{{ $company->name }}</span>
            @endif
            <div class="order-label">{{ __('Order') }}</div>
        </td>
        <td width="50%" class="barcode-cell">
            <div><span class="info-label">{{ __('Date') }}:</span> {{ $order->order_date?->format('d/m/Y') }}</div>
            <div><span class="info-label">{{ __('Number') }}:</span> {{ $order->orderNumber() }}</div>
            <img src="data:image/png;base64,{{ $barcodePng }}" style="max-width:200px;" alt="{{ $order->orderNumber() }}">
        </td>
    </tr>
</table>

<div class="divider"></div>

{{-- Company info --}}
<table class="layout-table">
    <tr>
        <td width="50%">
            <div><span class="info-label">{{ __('Business name') }}:</span> {{ $company->business_name }}</div>
            <div><span class="info-label">{{ __('Identity number') }}:</span> {{ $company->vat }}</div>
            <div><span class="info-label">{{ __('Phone') }}:</span> {{ $company->phone }}</div>
            <div><span class="info-label">E-mail:</span> {{ $company->email }}</div>
            <div><span class="info-label">Web:</span> {{ $company->website }}</div>
        </td>
        <td width="50%">
            <div><span class="info-label">{{ __('Address') }}:</span> @include('components.address.display', ['address' => $company->address])</div>
            <div><span class="info-label">{{ __('Seller') }}:</span> {{ !empty($order->seller) ? $order->seller->first_name.' '.$order->seller->last_name : '' }}</div>
            @if($showBranch ?? false)
            <div><span class="info-label">{{ __('Branch') }}:</span> {{ $order->branch->code }} - {{ $order->branch->name }}</div>
            @endif
        </td>
    </tr>
</table>

<div class="divider"></div>

{{-- Customer info --}}
<table class="layout-table">
    <tr>
        <td width="33%">
            <div><span class="info-label">{{ __('Customer') }}:</span> {{ $order->customer->name }}</div>
            <div><span class="info-label">{{ __('Phone') }}:</span> {{ $order->customer->phone }}</div>
            <div><span class="info-label">{{ __('Address') }}:</span> @include('components.address.display', ['address' => $order->customer->address])</div>
        </td>
        <td width="33%">
            <div><span class="info-label">{{ __('Business name') }}:</span> {{ $order->customer->business_name }}</div>
            <div><span class="info-label">{{ __('Mobile') }}:</span> {{ $order->customer->mobile }}</div>
        </td>
        <td width="33%">
            <div><span class="info-label">{{ __('Identity number') }}:</span> {{ $order->customer->vat }}</div>
            <div><span class="info-label">E-mail:</span> {{ $order->customer->email }}</div>
        </td>
    </tr>
</table>

<div class="divider"></div>

{{-- Order items --}}
<table class="items-table">
    <thead>
        <tr>
            <th scope="col">SKU/EAN</th>
            <th scope="col">{{ __('Product') }}</th>
            <th scope="col">{{ __('Price') }}</th>
            <th scope="col">{{ __('Tax') }}</th>
            <th scope="col">{{ __('Qty') }}</th>
            <th scope="col">{{ __('Discount') }}</th>
            <th scope="col">{{ __('Subtotal') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($order->items as $item)
        <tr>
            <td>{!! collect($item->product?->identifierCodes() ?? [])->map(fn (string $code) => e($code))->implode('<br>') !!}</td>
            <td>{{ $item->product->name ?? '' }}</td>
            <td>{{ $symbol }} {{ number_format($item->unit_price, 2, ',', '.') }}</td>
            <td>{{ $item->tax }}%</td>
            <td>{{ $item->quantity }}</td>
            <td>{{ $item->discount }}%</td>
            <td>{{ $symbol }} {{ number_format($item->getSubtotal(), 2, ',', '.') }}</td>
        </tr>
        @empty
        <tr><td colspan="7">{{ __('No items') }}</td></tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td colspan="5">&nbsp;</td>
            <th scope="row" class="text-right">{{ __('Taxes') }}</th>
            <td>{{ $symbol }} {{ number_format($order->getTax(), 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td colspan="5">&nbsp;</td>
            <th scope="row" class="text-right">{{ __('Total') }}</th>
            <td>{{ $symbol }} {{ number_format($order->getTotal(), 2, ',', '.') }}</td>
        </tr>
    </tfoot>
</table>

</body>
</html>
