@extends('backend.layouts.app')
@extends('backend.layouts.topbar')
@extends('backend.layouts.leftsidebar')
@extends('backend.layouts.footer')

@section('content')

<?php
$scs_keys =  App\Utilities\Enum\SSGCodeStatusEnum::getKeys();
$scs_values =  App\Utilities\Enum\SSGCodeStatusEnum::getValues();
$scs_keys_values =  App\Utilities\Enum\SSGCodeStatusEnum::getKeysValues();
// dd($scs_keys_values);
?>
<!-- start page title -->
<div class="block-header">
    <div class="row">
        <div class="col-lg-5 col-md-8 col-sm-12">
            <h2>SSG Code</h2>
        </div>
        <div class="col-lg-7 col-md-4 col-sm-12 text-right">
            <ul class="breadcrumb justify-content-end">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="icon-home"></i></a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Dashboard</a></li>
                <li class="breadcrumb-item active">SSG Code</li>
            </ul>
        </div>
    </div>
</div>
<!-- end page title -->

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="header">
                <h2>Filter</h2>
            </div>
            <div class="body pt-0">
                {{Form::open(['method' => 'get'])}}
                <div class="row">

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="product_id" class="mb-2">Product</label>
                            {!! Form::select('product_id', ['' => 'Select Product'] + $products, request('product_id'), ['id' => 'product_id', 'class' => 'form-control select2']) !!}
                        </div>
                    </div>

                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="code" class="mb-2">Code</label>
                            {!! Form::text('code', request('code') ?? '',['class'=>'form-control ', 'placeholder'=>'Code'])!!}
                        </div>
                    </div>

                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="serial" class="mb-2">Serial</label>
                            {!! Form::text('serial', request('serial') ?? '',['class'=>'form-control ', 'placeholder'=>'Serial'])!!}
                        </div>
                    </div>

                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="mobile" class="mb-2">Mobile</label>
                            {!! Form::text('mobile', request('mobile') ?? '',['class'=>'form-control', 'placeholder'=>'Mobile'])!!}
                        </div>
                    </div>

                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="sap_code" class="mb-2">SAP Code</label>
                            {!! Form::text('sap_code', request('sap_code') ?? '',['class'=>'form-control', 'autocomplete' => 'off', 'placeholder'=>'SAP Code'])!!}
                        </div>
                    </div>


                    <div class="col-md-2">
                        <div class="form-group">
                            <label class="mb-2">Status</label>
                            {!! Form::select('status', ['' => 'Select Status'] + $scs_keys_values, request('status'), ['class' => 'form-control select2']) !!}
                        </div>
                    </div>

                    @if (!empty($stationOptions))
                    <div class="col-md-2">
                        <div class="form-group">
                            <label class="mb-2">Printed by Station</label>
                            {!! Form::select('print_station_id', ['' => 'All'] + $stationOptions, request('print_station_id'), ['class' => 'form-control select2']) !!}
                        </div>
                    </div>
                    @endif

                    <div class="col-md-2">
                        <div class="form-group">
                            <label>&nbsp</label>
                            <div>
                                <button type="submit" class="btn btn-success mr-2"><i class="fa fa-search mr-1"></i>Filter</button>
                                <a type="button" class="btn btn-warning mr-2" href="{{ route('admin.ssgcodes.index') }}"><i class="fa fa-refresh mr-1"></i> <span>Reset</span></a>
                            </div>
                        </div>
                    </div>
                </div>
                <!--end /div-->
                {{ Form::close() }}
            </div>
            <!--end card-body-->
        </div>
        <!--end card-->
    </div>
    <!--end col-->
</div>

<div class="card">
    <div class="header">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <h2>
                    SSG Code List </span>
                </h2>
            </div>

        </div>
    </div>
    <div class="body pt-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped m-b-0 c_list">
                <thead>
                    <tr>
                        <th>Product SKU</th>
                        <th>SAP Code</th>
                        <th>Serial</th>
                        <th>Code</th>
                        <th>Status</th>
                        <th>Total Used</th>
                        <th>Uploaded By</th>
                        <th>Printed By</th>
                        <th>Uploaded IP</th>
                        <th>Mobile</th>
                        <th>Address</th>
                        <th>Updated At</th>
                        <th>Lat - Long</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ssgcodes as $ssgcode)
                    <tr>
                        <td>
                            {{ ($ssgcode->product->sku ?? '') }}
                            ({{ $ssgcode->product->product_name ?? '' }})
                        </td>

                        <td>{{ $ssgcode->product->sap_code ?? '' }}</td>

                        <td>{{ $ssgcode->serial }}</td>

                        <td>{{ substr_replace($ssgcode->code,'********',3,8) }}</td>

                        <td>
                            @include('includes.status', [
                            'status' => [
                            ['key' => $scs_keys[0], 'value' => $scs_values[0], 'class'=> 'badge-danger'],
                            ['key' => $scs_keys[1], 'value' => $scs_values[1], 'class'=> 'badge-success']
                            ],
                            'selected'=> $ssgcode->status
                            ])
                        </td>

                        <td>
                            {{-- Unique attempts: same mobile + IP on the same day counts once. Raw count in tooltip. --}}
                            <a href="{{ route('admin.ssgcodes.scan-logs', $ssgcode->id) }}" target="_blank" rel="noopener"
                                title="Raw scan count: {{ $ssgcode->total_used }}">{{ $uniqueCounts[$ssgcode->code] ?? $ssgcode->total_used }}</a>
                        </td>

                        <td>{{ $ssgcode->uploader->name ?? '' }}</td>

                        <td>{{ $printedBy[(string) $ssgcode->serial] ?? '' }}</td>

                        <td>{{ $ssgcode->uploaded_ip }}</td>

                        <td>{{ $ssgcode->mobile }}</td>

                        <td>{{ $ssgcode->address }}</td>

                        <td>{{ optional($ssgcode->updated_at)->format('d-m-Y') }}</td>

                        <td>{{ $ssgcode->lat }} - {{ $ssgcode->long }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="13" class="text-center text-danger">
                            No Data Found
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>

        </div>

        {{-- Simple pagination (no total count — counting 13M rows is too slow) --}}
        <nav class="d-flex justify-content-between align-items-center mt-3">
            <span class="text-muted">
                @if($ssgcodes->count())
                    Showing {{ $ssgcodes->firstItem() }} &ndash; {{ $ssgcodes->lastItem() }}
                @endif
            </span>
            <ul class="pagination mb-0">
                <li class="page-item {{ $ssgcodes->onFirstPage() ? 'disabled' : '' }}">
                    <a class="page-link" href="{{ $ssgcodes->previousPageUrl() ?? '#' }}">&laquo; Previous</a>
                </li>
                <li class="page-item {{ $ssgcodes->hasMorePages() ? '' : 'disabled' }}">
                    <a class="page-link" href="{{ $ssgcodes->nextPageUrl() ?? '#' }}">Next &raquo;</a>
                </li>
            </ul>
        </nav>


    </div>
</div>



{{-- upload modal --}}

@endsection


@push('custom_scripts')

@endpush