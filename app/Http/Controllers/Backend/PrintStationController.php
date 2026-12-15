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

        $data['stations'] = PrintStation::with('products:products.id,products.sku,products.product_name,products.sap_code')->orderBy('id', 'desc')->paginate(20);

        $stationIds = $data['stations']->pluck('id');
        $data['progress'] = StationCodeItem::whereIn('print_station_id', $stationIds)
            ->select('print_station_id', 'status', DB::raw('count(*) as total'))
            ->groupBy('print_station_id', 'status')
            ->get()
            ->groupBy('print_station_id')
            ->map(function ($rows) { return $rows->pluck('total', 'status'); });

        // Body print requests still waiting, per product.
        $productIds = $data['stations']->pluck('products')->flatten()->pluck('id')->unique()->values();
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
            'product_ids' => ['nullable', 'array', $this->productsRule()],
            'product_ids.*' => 'integer|exists:products,id',
            'ip_check' => 'nullable|in:0,1',
            'allowed_ips' => ['nullable', 'required_if:ip_check,1', 'string', 'max:500', $this->ipRule()],
        ], $this->ipMessages());

        $plainKey = Str::random(48);

        $station = PrintStation::create([
            'name' => $request->name,
            'device_id' => $request->device_id,
            'api_key_hash' => PrintStation::hashKey($plainKey),
            'ip_check' => (int) $request->input('ip_check', 0),
            'allowed_ips' => implode(', ', PrintStation::parseIps($request->allowed_ips)) ?: null,
            'is_active' => 1,
            'created_by' => Auth::id(),
        ]);
        $station->products()->sync(array_map('intval', (array) $request->input('product_ids', [])));

        return redirect()->route('admin.print-stations.index')
            ->with('success', ['Print Station created.'])
            ->with('station_key', $plainKey);
    }

    public function edit($id)
    {
        $this->authorizeAccess();

        $station = PrintStation::findOrFail($id);

        return view('backend.print_station.form', [
            'station' => $station,
            'products' => $this->productOptions($station->products()->pluck('products.id')->all()),
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAccess();
        $station = PrintStation::findOrFail($id);
        $request->validate([
            'name' => 'required|string|max:100',
            'device_id' => 'required|string|max:64|unique:print_stations,device_id,' . $station->id,
            'product_ids' => ['nullable', 'array', $this->productsRule()],
            'product_ids.*' => 'integer|exists:products,id',
            'ip_check' => 'nullable|in:0,1',
            'allowed_ips' => ['nullable', 'required_if:ip_check,1', 'string', 'max:500', $this->ipRule()],
            'is_active' => 'nullable|in:0,1',
        ], $this->ipMessages());

        $station->update([
            'name' => $request->name,
            'device_id' => $request->device_id,
            'ip_check' => (int) $request->input('ip_check', 0),
            'allowed_ips' => implode(', ', PrintStation::parseIps($request->allowed_ips)) ?: null,
            'is_active' => (int) $request->input('is_active', 0),
            'updated_by' => Auth::id(),
        ]);
        $station->products()->sync(array_map('intval', (array) $request->input('product_ids', [])));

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

    /** With several products, the station tells which one by SAP code, so each needs its own SAP code. */
    private function productsRule()
    {
        return function ($attribute, $value, $fail) {
            $ids = array_unique(array_map('intval', (array) $value));
            if (count($ids) < 2) {
                return;
            }
            $products = Product::whereIn('id', $ids)->get(['product_name', 'sap_code']);
            $missing = $products->filter(function ($p) { return trim((string) $p->sap_code) === ''; });
            if ($missing->isNotEmpty()) {
                return $fail('With more than one product, every product needs a SAP code. Missing: ' . $missing->pluck('product_name')->implode(', '));
            }
            if ($products->pluck('sap_code')->unique()->count() !== $products->count()) {
                return $fail('Two of the chosen products have the same SAP code.');
            }
        };
    }

    /** Every entry must be an IP (v4/v6) or a CIDR range like 192.168.1.0/24. */
    private function ipMessages(): array
    {
        return ['allowed_ips.required_if' => 'IP check is on: give at least one IP, or untick IP check.'];
    }

    private function ipRule()
    {
        return function ($attribute, $value, $fail) {
            $ips = PrintStation::parseIps($value);
            foreach ($ips as $ip) {
                [$addr, $bits] = array_pad(explode('/', $ip, 2), 2, null);
                $max = filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
                if (!filter_var($addr, FILTER_VALIDATE_IP) || ($bits !== null && (!ctype_digit($bits) || (int) $bits > $max))) {
                    return $fail('Not a valid IP: ' . $ip);
                }
            }
        };
    }

    /**
     * Only active Body print products (Usual print type = Body print), with how many Body print codes wait for each.
     * The station's current products stay in the list even if changed to Sticker later.
     */
    private function productOptions(array $keepProductIds = []): array
    {
        $waiting = PrintStationService::stationRequestsQuery()
            ->select('product_id', DB::raw('sum(total_complete) - sum(station_printed) as codes_left'))
            ->groupBy('product_id')
            ->pluck('codes_left', 'product_id');

        return Product::where(function ($q) use ($keepProductIds) {
                $q->where('status', 1)->where('default_print_mode', 1);
                if ($keepProductIds) {
                    $q->orWhereIn('id', $keepProductIds);
                }
            })
            ->orderBy('sku')
            ->get(['id', 'sku', 'product_name', 'sap_code'])
            ->mapWithKeys(function ($p) use ($waiting) {
                $left = (int) ($waiting[$p->id] ?? 0);
                $sap = $p->sap_code ? ' [' . $p->sap_code . ']' : '';
                return [$p->id => $p->product_name . $sap . ($left ? ' - ' . number_format($left) . ' codes waiting' : '')];
            })
            ->toArray();
    }
}
