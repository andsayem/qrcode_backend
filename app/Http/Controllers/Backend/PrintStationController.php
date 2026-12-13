<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PrintStation;
use App\Models\Product;
use App\Models\StationCodeItem;
use App\Models\StationPrintLog;
use App\Services\PrintStation\PrintStationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin: manage Print Stations (device + key), choose the product, see the print log.
 * A station takes codes only from "Body print" requests of its product, oldest first.
 * Uses the existing "request-code-edit" permission.
 */
class PrintStationController extends Controller
{
    private function authorizeAccess()
    {
        abort_if(!auth()->user()->can('request-code-edit'), 403);
    }

    public function index()
    {
        $this->authorizeAccess();

        $data['stations'] = PrintStation::with('product:id,sku,product_name')->orderBy('id', 'desc')->paginate(20);

        $stationIds = $data['stations']->pluck('id');
        $data['progress'] = StationCodeItem::whereIn('print_station_id', $stationIds)
            ->select('print_station_id', 'status', DB::raw('count(*) as total'))
            ->groupBy('print_station_id', 'status')
            ->get()
            ->groupBy('print_station_id')
            ->map(function ($rows) { return $rows->pluck('total', 'status'); });

        // Body print requests still waiting, per product.
        $productIds = $data['stations']->pluck('product_id')->filter()->unique()->values();
        $data['waiting'] = PrintStationService::stationRequestsQuery()
            ->whereIn('product_id', $productIds)
            ->select('product_id', DB::raw('count(*) as requests'), DB::raw('sum(total_complete) - sum(station_printed) as codes_left'))
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        return view('backend.print_station.index')->with($data);
    }

    public function create()
    {
        $this->authorizeAccess();

        return view('backend.print_station.form', [
            'station' => new PrintStation(['is_active' => 1]),
            'products' => $this->productOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();
        $request->validate([
            'name' => 'required|string|max:100',
            'device_id' => 'required|string|max:64|unique:print_stations,device_id',
            'product_id' => 'nullable|integer|exists:products,id',
        ]);

        $plainKey = Str::random(48);

        PrintStation::create([
            'name' => $request->name,
            'device_id' => $request->device_id,
            'api_key_hash' => PrintStation::hashKey($plainKey),
            'product_id' => $request->product_id ?: null,
            'is_active' => 1,
            'created_by' => Auth::id(),
        ]);

        return redirect()->route('admin.print-stations.index')
            ->with('success', ['Print Station created.'])
            ->with('station_key', $plainKey);
    }

    public function edit($id)
    {
        $this->authorizeAccess();

        return view('backend.print_station.form', [
            'station' => PrintStation::findOrFail($id),
            'products' => $this->productOptions(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAccess();
        $station = PrintStation::findOrFail($id);
        $request->validate([
            'name' => 'required|string|max:100',
            'device_id' => 'required|string|max:64|unique:print_stations,device_id,' . $station->id,
            'product_id' => 'nullable|integer|exists:products,id',
            'is_active' => 'nullable|in:0,1',
        ]);

        $station->update([
            'name' => $request->name,
            'device_id' => $request->device_id,
            'product_id' => $request->product_id ?: null,
            'is_active' => (int) $request->input('is_active', 0),
            'updated_by' => Auth::id(),
        ]);

        return redirect()->route('admin.print-stations.index')->with('success', ['Print Station updated.']);
    }

    public function regenerateKey($id)
    {
        $this->authorizeAccess();
        $station = PrintStation::findOrFail($id);
        $plainKey = Str::random(48);
        $station->update(['api_key_hash' => PrintStation::hashKey($plainKey), 'updated_by' => Auth::id()]);

        return redirect()->route('admin.print-stations.index')
            ->with('success', ['New key created. The old key no longer works.'])
            ->with('station_key', $plainKey);
    }

    public function logs(Request $request)
    {
        $this->authorizeAccess();

        $query = StationPrintLog::with('station:id,name,device_id')->orderBy('id', 'desc');
        if ($request->filled('print_station_id')) {
            $query->where('print_station_id', $request->print_station_id);
        }
        if ($request->filled('result')) {
            $query->where('result', $request->result);
        }
        if ($request->filled('serial')) {
            $query->where('serial', $request->serial);
        }
        if ($request->filled('batch_id')) {
            $query->where('batch_id', $request->batch_id);
        }

        return view('backend.print_station.logs', [
            'logs' => $query->paginate(50)->appends($request->all()),
            'stations' => PrintStation::orderBy('name')->pluck('name', 'id')->toArray(),
        ]);
    }

    /** Active products, with how many Body print codes are waiting for each. */
    private function productOptions(): array
    {
        $waiting = PrintStationService::stationRequestsQuery()
            ->select('product_id', DB::raw('sum(total_complete) - sum(station_printed) as codes_left'))
            ->groupBy('product_id')
            ->pluck('codes_left', 'product_id');

        return Product::where('status', 1)
            ->orderBy('sku')
            ->get(['id', 'sku', 'product_name'])
            ->mapWithKeys(function ($p) use ($waiting) {
                $left = (int) ($waiting[$p->id] ?? 0);
                return [$p->id => $p->sku . ' (' . $p->product_name . ')' . ($left ? ' - ' . number_format($left) . ' Body print codes waiting' : '')];
            })
            ->toArray();
    }
}
