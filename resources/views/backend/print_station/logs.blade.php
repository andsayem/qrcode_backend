@extends('backend.layouts.app')
@extends('backend.layouts.topbar')
@extends('backend.layouts.leftsidebar')
@extends('backend.layouts.footer')

@section('content')

<div class="block-header">
    <div class="row">
        <div class="col-lg-5 col-md-8 col-sm-12">
            <h2>Print Station Log</h2>
        </div>
        <div class="col-lg-7 col-md-4 col-sm-12 text-right">
            <ul class="breadcrumb justify-content-end">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="icon-home"></i></a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.print-stations.index') }}">Print Station</a></li>
                <li class="breadcrumb-item active">Log</li>
            </ul>
        </div>
    </div>
</div>

<div class="card">
    <div class="header"><h2>Filter</h2></div>
    <div class="body pt-0">
        {{ Form::open(['method' => 'get']) }}
        <div class="row">
            <div class="col-md-3">
                <label class="mb-2">Station</label>
                {!! Form::select('print_station_id', ['' => 'All'] + $stations, request('print_station_id'), ['class' => 'form-control']) !!}
            </div>
            <div class="col-md-2">
                <label class="mb-2">Result</label>
                {!! Form::select('result', ['' => 'All', 'good' => 'Good', 'bad' => 'Bad'], request('result'), ['class' => 'form-control']) !!}
            </div>
            <div class="col-md-2">
                <label class="mb-2">Serial</label>
                {{ Form::text('serial', request('serial'), ['class' => 'form-control']) }}
            </div>
            <div class="col-md-3">
                <label class="mb-2">Batch ID</label>
                {{ Form::text('batch_id', request('batch_id'), ['class' => 'form-control']) }}
            </div>
            <div class="col-md-2">
                <label>&nbsp;</label>
                <div>
                    <button type="submit" class="btn btn-success mr-2"><i class="fa fa-search mr-1"></i>Filter</button>
                    <a class="btn btn-warning" href="{{ route('admin.print-stations.logs') }}"><i class="fa fa-refresh"></i></a>
                </div>
            </div>
        </div>
        {{ Form::close() }}
    </div>
</div>

<div class="card">
    <div class="header"><h2>Log <span class="badge badge-info fill">{{ $logs->total() }}</span></h2></div>
    <div class="body pt-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped m-b-0 c_list">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Station</th>
                        <th>Serial</th>
                        <th>Result</th>
                        <th>Reason</th>
                        <th>Read Code</th>
                        <th>Reprint</th>
                        <th>Batch</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ optional($log->printed_at)->format('d-m-Y h:i:s A') }}</td>
                            <td>{{ $log->station->name ?? '' }}</td>
                            <td>{{ $log->serial }}</td>
                            <td>
                                @if ($log->result === 'good')
                                    <span class="badge badge-success">GOOD</span>
                                @else
                                    <span class="badge badge-danger">BAD</span>
                                @endif
                            </td>
                            <td>{{ $log->reason }}</td>
                            <td style="max-width:220px; word-break:break-all;">{{ $log->read_code }}</td>
                            <td>{{ $log->reprint ? 'Yes' : 'No' }}</td>
                            <td><small>{{ $log->batch_id }}</small></td>
                            <td>{{ $log->note }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('/includes/paginate', ['paginator' => $logs])
    </div>
</div>
@endsection
