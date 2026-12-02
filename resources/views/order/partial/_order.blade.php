<link href="https://fonts.googleapis.com/css2?family=Libre+Barcode+128+Text&display=swap" rel="stylesheet">
<style>
    .barcode-128 {
        font-size: 48px;
        font-family: 'Libre Barcode 128 Text', cursive;
    }
</style>
<div class="card">
    <div class="card-body">
        <div class="row">
            <div class="col">
                @if(empty(Auth::user()->company->logo))
                    {{ Auth::user()->company->name }}
                @else
                    <img src="/storage/company/{{ \Illuminate\Support\Str::slug(Auth::user()->company->name, '_') }}/{{ Auth::user()->company->logo }}" alt="{{ config('app.name') }}" class="logo">
                @endif
            </div>
            <div class="col">
                <div class="mt-4">
                    <span>{{ __('Date') }}:</span>
                    {{ $order->order_date?->format('d/m/Y') }}
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <h1 class="fs-3">{{ __('Order') }}</h1>
            </div>
            <div class="col">
                <div>
                    <span>{{ __('Number') }}:</span>
                </div>
                <span class="barcode-128">
                    {{ $order->orderNumber() }}
                </span>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <div>
                    <span>{{ __('Business name') }}:</span>
                    {{ Auth::user()->company->business_name }}
                </div>
                <div>
                    <span>{{ __('Identity number') }}:</span>
                    {{ Auth::user()->company->vat }}
                </div>
                <div>
                    <span>{{ __('Phone') }}:</span>
                    {{ \App\Helpers\PhoneHelper::format((string) Auth::user()->company->phone) }}
                </div>
                <div class="">
                    <span>E-mail:</span> {{ Auth::user()->company->email }}
                </div>
                <div class="">
                    <span>Web:</span> {{ Auth::user()->company->website }}
                </div>
            </div>
            <div class="col">
                <div>
                    <span>{{ __('Address') }}:</span> @include('components.address.display', ['address' => Auth::user()->company->address])
                </div>
                <div>
                    <span>{{ __('Seller') }}:</span>
                    {{ !empty($order->seller) ? $order->seller->first_name.' '.$order->seller->last_name : '' }}
                </div>
                @if($showBranch ?? false)
                <div>
                    <span>{{ __('Branch') }}:</span> {{ $order->branch->code }} - {{ $order->branch->name }}
                </div>
                @endif
            </div>
        </div>
    </div>
</div><!--./card-->
<div class="card mt-2">
    <div class="card-body">
        <div class="row">
            <div class="col">
                <span>{{ __('Customer') }}:</span> {{ $order->customer->name }}
            </div>
            <div class="col">
                <span>{{ __('Business name') }}:</span> {{ $order->customer->business_name }}
            </div>
            <div class="col">
                <span>{{ __('Identity number') }}:</span> {{ $order->customer->vat }}
            </div>
        </div><!--./row-->
        <div class="row">
            <div class="col">
                <span>{{ __('Phone') }}:</span> {{ $order->customer->phone }}
            </div>
            <div class="col">
                <span>{{ __('Mobile') }}:</span> {{ $order->customer->mobile }}
            </div>
            <div class="col">
                <span>E-mail:</span> {{ $order->customer->email }}
            </div>
        </div><!--./row-->
        <div class="row">
            <div class="col">
                <span>{{ __('Address') }}:</span> @include('components.address.display', ['address' => $order->customer->address])
            </div>
        </div>
    </div>
</div><!--./card-->
<div class="card mt-2">
    <div class="card-body">
        <table class="table table-bordered table-striped table-hover">
            <thead>
            <tr>
                <th scope="col">SKU/EAN</th>
                <th scope="col" width="60%">{{ __('Product') }}</th>
                <th scope="col">{{ __('Price') }}</th>
                <th scope="col">{{ __('Tax') }}</th>
                <th scope="col">{{ __('Quantity') }}</th>
                <th scope="col">{{ __('Discount') }}</th>
                <th scope="col">{{ __('Subtotal') }}</th>
            </tr>
            </thead>
            <tbody id="order-items">
            @if($order->items()->count() == 0)
                <tr id="row-no-data">
                    <td colspan="7">{{ __('No items') }}</td>
                </tr>
            @else
                @foreach($order->items as $item)
                    <tr>
                        <td>{!! collect($item->product?->identifierCodes() ?? [])->map(fn (string $code) => e($code))->implode('<br>') !!}</td>
                        <td>
                            @if(!empty($item->product->photo))
                                <img src="{{ App\Helpers\ImageHelper::render(public_path('/asset/upload/product/'.$item->product->id.'/'.$item->product->photo)) }}"
                                     alt="" width="100" class="img-fluid img-thumbnail">
                            @endif
                            {{ (!empty($item->product)) ? $item->product->name : '' }}
                        </td>
                        <td>{{ App\Helpers\CurrencyHelper::symbol() }} {{ number_format($item->unit_price, 2, ',', '.') }}</td>
                        <td>{{ (!empty($item->tax)) ? $item->tax : '' }}%</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->discount }}%</td>
                        <td>{{ App\Helpers\CurrencyHelper::symbol() }} {{ number_format($item->getSubtotal(), 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            @endif
            </tbody>
            <tfoot>
            <tr>
                <td colspan="5">&nbsp;</td>
                <th scope="row" class="text-right">{{ __('Taxes') }}</th>
                <td class="fw-bold">{{ App\Helpers\CurrencyHelper::symbol() }} {{ number_format($order->getTax(), 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="5">&nbsp;</td>
                <th scope="row" class="text-right">{{ __('Total') }}</th>
                <td class="fw-bold">{{ App\Helpers\CurrencyHelper::symbol() }} {{ number_format($order->getTotal(), 2, ',', '.') }}</td>
            </tr>
            </tfoot>
        </table>
    </div>
</div><!--./card-->

