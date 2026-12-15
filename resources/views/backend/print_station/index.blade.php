@extends('backend.layouts.app')
@extends('backend.layouts.topbar')
@extends('backend.layouts.leftsidebar')
@extends('backend.layouts.footer')

@section('content')

<div class="block-header">
    <div class="row">
        <div class="col-lg-5 col-md-8 col-sm-12">
            <h2>Print Station</h2>
        </div>
        <div class="col-lg-7 col-md-4 col-sm-12 text-right">
            <ul class="breadcrumb justify-content-end">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="icon-home"></i></a></li>
                <li class="breadcrumb-item">Dashboard</li>
                <li class="breadcrumb-item active">Print Station</li>
            </ul>
        </div>
    </div>
</div>

@if (session('station_key'))
<div class="alert alert-warning">
    <strong>Device key (copy now, it will not be shown again):</strong>
    <div class="mt-2"><code style="font-size:15px; user-select:all;">{{ session('station_key') }}</code></div>
    <small>Station sends it as header: <code>Authorization: Bearer &lt;key&gt;</code></small>
</div>
@endif

<div class="card">
    <div class="header">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <h2>Print Station List <span class="badge badge-info fill">{{ $stations->total() }}</span></h2>
            </div>
            <div class="col-lg-6 text-right">
                <a href="{{ route('admin.print-stations.logs') }}" class="btn btn-sm px-3 btn-outline-info"><i class="fa fa-list"></i> <span>Print Log</span></a>
                <a href="{{ route('admin.print-stations.create') }}" class="btn btn-sm px-3 btn-info"><i class="fa fa-plus"></i> <span>Create</span></a>
            </div>
        </div>
    </div>

    <div class="body pt-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped m-b-0 c_list">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Device ID</th>
                        <th>Products (Body print codes left)</th>
                        <th>Good</th>
                        <th>Bad (waiting reprint)</th>
                        <th>Reserved</th>
                        <th>Allowed IP</th>
                        <th>Last Seen</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($stations as $station)
                        @php $p = $progress[$station->id] ?? collect(); @endphp
                        <tr>
                            <td>{{ $station->name }}</td>
                            <td><code>{{ $station->device_id }}</code></td>
                            <td>
                                @forelse ($station->products as $product)
                                    @php $w = $waiting[$product->id] ?? null; @endphp
                                    <div>
                                        {{ $product->product_name }}@if ($product->sap_code) [{{ $product->sap_code }}]@endif
                                        @if ($w)
                                            <small class="text-muted">({{ number_format(max(0, (int) $w->codes_left)) }} left, {{ $w->requests }} request{{ $w->requests > 1 ? 's' : '' }})</small>
                                        @else
                                            <small class="text-danger">(0 left)</small>
                                        @endif
                                    </div>
                                @empty
                                    <span class="text-muted">None</span>
                                @endforelse
                            </td>
                            <td>{{ number_format((int) ($p['good'] ?? 0)) }}</td>
                            <td>{{ number_format((int) ($p['bad'] ?? 0)) }}</td>
                            <td>{{ number_format((int) ($p['reserved'] ?? 0)) }}</td>
                            <td>
                                @if ($station->ipCheckOn())
                                    <code>{{ $station->allowed_ips }}</code>
                                @else
                                    <span class="text-muted">Any IP (key only)</span>
                                    @if ($station->allowed_ips)<br><small class="text-muted" title="Saved but not used while IP check is off">saved: {{ $station->allowed_ips }}</small>@endif
                                @endif
                            </td>
                            <td>
                                {{ $station->last_seen_at ? $station->last_seen_at->format('d-m-Y h:i A') : '-' }}
                                @if ($station->last_ip)
                                    <br><small>from <code>{{ $station->last_ip }}</code></small>
                                    @if (!$station->ipAllowed($station->last_ip)) <span class="badge badge-danger">IP not allowed</span> @endif
                                @endif
                            </td>
                            <td>
                                @if ((int) $station->is_active === 1)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-default">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('admin.print-stations.edit', $station->id) }}" class="btn btn-outline-info btn-sm mr-2" title="Edit"><i class="fa fa-edit"></i></a>
                                {{ Form::open(['route' => ['admin.print-stations.regenerate-key', $station->id], 'method' => 'post', 'style' => 'display:inline']) }}
                                    <button type="submit" class="btn btn-outline-warning btn-sm" title="New key">New Key</button>
                                {{ Form::close() }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('/includes/paginate', ['paginator' => $stations])
    </div>
</div>
@endsection
