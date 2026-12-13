@extends('backend.layouts.app')
@extends('backend.layouts.topbar')
@extends('backend.layouts.leftsidebar')
@extends('backend.layouts.footer')

@section('content')

<div class="block-header">
    <div class="row">
        <div class="col-lg-5 col-md-8 col-sm-12">
            <h2>{{ $station->exists ? 'Edit Print Station' : 'Create Print Station' }}</h2>
        </div>
        <div class="col-lg-7 col-md-4 col-sm-12 text-right">
            <ul class="breadcrumb justify-content-end">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="icon-home"></i></a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.print-stations.index') }}">Print Station</a></li>
                <li class="breadcrumb-item active">{{ $station->exists ? 'Edit' : 'Create' }}</li>
            </ul>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12 mx-auto">
        <div class="card">
            <div class="card-body order-list">
                @if ($station->exists)
                    {{ Form::open(['route' => ['admin.print-stations.update', $station->id], 'method' => 'put']) }}
                @else
                    {{ Form::open(['route' => 'admin.print-stations.store']) }}
                @endif

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group row required">
                            <label class="col-sm-4 col-form-label control-label">Name</label>
                            <div class="col-sm-8">
                                {{ Form::text('name', old('name', $station->name), ['class' => 'form-control', 'placeholder' => 'e.g. Line 1 Station']) }}
                                @include('/includes/validationmessages', ['field_name' => 'name'])
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-group row required">
                            <label class="col-sm-4 col-form-label control-label">Device ID</label>
                            <div class="col-sm-8">
                                {{ Form::text('device_id', old('device_id', $station->device_id), ['class' => 'form-control', 'placeholder' => 'Same device_id the station sends']) }}
                                @include('/includes/validationmessages', ['field_name' => 'device_id'])
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-group row">
                            <label class="col-sm-4 col-form-label control-label">Products</label>
                            <div class="col-sm-8">
                                {!! Form::select('product_ids[]', $products, old('product_ids', $station->exists ? $station->products->pluck('id')->all() : []), ['class' => 'form-control select2', 'multiple' => 'multiple', 'data-placeholder' => 'Choose one or more products']) !!}
                                <small class="text-muted">Only products with Usual print type = Body print are listed. The station takes codes only from Body print requests of these products, oldest first.
                                    With more than one product, the station must send the SAP code of the product it is printing.</small>
                                @include('/includes/validationmessages', ['field_name' => 'product_ids'])
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-group row required">
                            <label class="col-sm-4 col-form-label control-label">Allowed IP</label>
                            <div class="col-sm-8">
                                {{ Form::text('allowed_ips', old('allowed_ips', $station->allowed_ips), ['class' => 'form-control', 'placeholder' => 'e.g. 103.10.20.30 or 192.168.1.50, 192.168.1.51']) }}
                                <small class="text-muted">The station works only from these IPs (key and IP must both match). Several IPs: separate with a comma. A range like 192.168.1.0/24 also works.
                                @if ($station->last_ip) Last call came from <code>{{ $station->last_ip }}</code>. @endif</small>
                                @include('/includes/validationmessages', ['field_name' => 'allowed_ips'])
                            </div>
                        </div>
                    </div>

                    @if ($station->exists)
                    <div class="col-md-6">
                        <div class="form-group row">
                            <label class="col-sm-4 col-form-label control-label">Status</label>
                            <div class="col-sm-8">
                                {!! Form::select('is_active', ['1' => 'Active', '0' => 'Inactive'], old('is_active', (string) $station->is_active), ['class' => 'form-control']) !!}
                            </div>
                        </div>
                    </div>
                    @endif

                    <div class="col-md-12 text-right">
                        <button type="submit" class="btn btn-success mt-2"><i class="ti-check-box mr-2"></i>Save Now</button>
                    </div>
                </div>
                {{ Form::close() }}
            </div>
        </div>
    </div>
</div>
@endsection
