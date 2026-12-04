@extends('layouts.app')

@section('content')
    @include('layouts.partials._header', ['title' => __('Carriers'), 'count' => $carriers->count()])

    @can('manage global catalog')
    <div class="mb-3">
        <a href="{{ url('/carrier/create') }}" class="btn btn-primary">
            <i class="las la-plus"></i> {{ __('New carrier') }}
        </a>
    </div>
    @endcan

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-striped table-hover mb-0">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Name') }}</th>
                            <th scope="col">{{ __('Country') }}</th>
                            <th scope="col">{{ __('Phone') }}</th>
                            <th scope="col">{{ __('Website') }}</th>
                            <th scope="col">{{ __('Devices') }}</th>
                            @can('manage global catalog')
                            <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($carriers as $carrier)
                            <tr>
                                <td>{{ $carrier->name }}</td>
                                <td class="text-nowrap">@if($carrier->country){{ $carrier->country->flag }} {{ $carrier->country->name }}@endif</td>
                                <td class="text-nowrap">{{ $carrier->phone }}</td>
                                <td>
                                    @if($carrier->website)
                                        <a href="{{ $carrier->website }}" target="_blank" rel="noopener noreferrer">{{ $carrier->website }}</a>
                                    @endif
                                </td>
                                <td>{{ $carrier->devices_count }}</td>
                                @can('manage global catalog')
                                <td class="text-nowrap">
                                    <a href="{{ url('/carrier/update/'.$carrier->id) }}" class="btn btn-xs btn-warning" title="{{ __('Edit') }}">
                                        <i class="las la-pen"></i>
                                    </a>
                                    <form method="POST" action="{{ url('/carrier/delete/'.$carrier->id) }}" class="d-inline"
                                          onsubmit="return confirm('{{ __('Are you sure you want to delete this carrier?') }}')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-danger" title="{{ __('Delete') }}">
                                            <i class="las la-trash"></i>
                                        </button>
                                    </form>
                                </td>
                                @endcan
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ Auth::user()->can('manage global catalog') ? 6 : 5 }}" class="text-center text-muted py-4">{{ __('No carriers found') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
