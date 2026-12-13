<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PrintStation\PrintStationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * API for "SSG Print & Check Station".
 * Auth: Authorization: Bearer <device key>  (PrintStationAuth middleware)
 *
 * GET  /api/station/serials/next?device_id=..&sap_code=..&count=..
 *      sap_code = product now on the line; must be one of the station's products. Optional when the station has only one.
 * Auth also needs the caller IP to be one of the station allowed IPs.
 * POST /api/station/items/good   {id, device_id, batch_id, serial, read_code, reprint, time}
 * POST /api/station/items/bad    {id, device_id, batch_id, serial, result, reason, read_code, reprint, time}
 * POST bodies may also be {"device_id":..,"items":[{...},{...}]} to send many at once.
 */
class PrintStationApiController extends Controller
{
    private $service;

    public function __construct(PrintStationService $service)
    {
        $this->service = $service;
    }

    public function next(Request $request)
    {
        $v = Validator::make($request->all(), ['count' => 'nullable|integer|min:1', 'sap_code' => 'nullable|string|max:255']);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'error' => 'validation', 'messages' => $v->errors()], 422);
        }

        [$status, $body] = $this->service->next($this->station($request), (int) $request->input('count', 100), $request->input('sap_code'));

        return response()->json($body, $status);
    }

    public function good(Request $request)
    {
        return $this->handle($request, 'good');
    }

    public function bad(Request $request)
    {
        return $this->handle($request, 'bad');
    }

    private function handle(Request $request, string $type)
    {
        $station = $this->station($request);
        $rules = [
            'id' => 'required|string|max:64',
            'batch_id' => 'nullable|string|max:40',
            'serial' => 'required|max:30',
            'read_code' => 'nullable|string|max:1000',
            'reprint' => 'nullable',
            'time' => 'nullable|date',
        ];
        if ($type === 'bad') {
            $rules['reason'] = 'required|in:no_read,wrong_code';
        }

        $items = $request->has('items') ? (array) $request->input('items') : [$request->all()];
        $results = [];
        $lastStatus = 200;

        foreach ($items as $in) {
            $in = (array) $in;
            $v = Validator::make($in, $rules);
            if ($v->fails()) {
                $lastStatus = 422;
                $results[] = ['id' => $in['id'] ?? null, 'ok' => false, 'error' => 'validation', 'messages' => $v->errors()];
                continue;
            }
            $in['serial'] = (string) $in['serial'];

            try {
                [$status, $body] = $type === 'good'
                    ? $this->service->good($station, $in, $request->ip())
                    : $this->service->bad($station, $in);
            } catch (\Illuminate\Database\QueryException $e) {
                // Same "id" sent twice at the same moment: the unique key stops the second one.
                if ((string) $e->getCode() === '23000') {
                    [$status, $body] = [200, ['ok' => true, 'duplicate' => true]];
                } else {
                    report($e);
                    [$status, $body] = [500, ['ok' => false, 'error' => 'server_error']];
                }
            }
            if ($status !== 200) {
                $lastStatus = $status;
            }
            $results[] = ['id' => $in['id']] + $body;
        }

        if (!$request->has('items')) {
            $one = $results[0];
            unset($one['id']);
            return response()->json($one, $lastStatus);
        }

        $allOk = collect($results)->every(function ($r) { return !empty($r['ok']); });

        return response()->json(['ok' => $allOk, 'results' => $results], 200);
    }

    private function station(Request $request)
    {
        return $request->attributes->get('print_station');
    }
}
