<?php

namespace App\Services\PrintStation;

use App\Models\PrintStation;
use App\Models\Product;
use App\Models\RequestCode;
use App\Models\SSGCodeDetail;
use App\Models\StationBatch;
use App\Models\StationCodeItem;
use App\Models\StationPrintLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Station flow, next to the old flow:
 *  - next : reserve unprinted code_details of one of the station's products (oldest Body print request first)
 *  - good : activate one code, same as "Printing Process" does for a whole request today
 *           (insert into ssg_code_details + code_details.is_print = 1). Good is final.
 *  - bad  : only log; the code stays inactive and stays with this device for a reprint.
 */
class PrintStationService
{
    /** @return array [httpStatus, body] */
    public function next(PrintStation $station, int $count, ?string $sapCode = null): array
    {
        [$product, $error] = $this->pickProduct($station, $sapCode);
        if ($error) {
            return $error;
        }

        $count = max(1, min($count, (int) config('print_station.max_count', 1000)));
        $expiredBefore = now()->subMinutes((int) config('print_station.reserve_minutes', 30));

        return DB::transaction(function () use ($station, $product, $count, $expiredBefore) {
            // Oldest Body print request of this product first. A request is used up before the next one starts.
            $requestIds = self::stationRequestsQuery()
                ->where('product_id', $product->id)
                ->orderBy('id')
                ->pluck('id');

            $requestCode = null;
            $rows = collect();
            foreach ($requestIds as $requestId) {
                // Lock the request row so two stations never get the same codes.
                $requestCode = RequestCode::withoutGlobalScopes()
                    ->with('product:id,sku,product_name')
                    ->where('id', $requestId)
                    ->lockForUpdate()
                    ->first();

                $rows = DB::table('code_details as cd')
                    ->leftJoin('station_code_items as s', 's.code_detail_id', '=', 'cd.id')
                    ->where('cd.request_code_id', $requestId)
                    ->where('cd.is_print', 0)
                    ->where(function ($q) use ($expiredBefore) {
                        $q->whereNull('s.id')
                            ->orWhere(function ($q2) use ($expiredBefore) {
                                $q2->where('s.status', StationCodeItem::RESERVED)
                                    ->where('s.reserved_at', '<', $expiredBefore);
                            });
                    })
                    ->orderBy('cd.id')
                    ->limit($count)
                    ->get(['cd.id', 'cd.serial', 'cd.final_unique_code', 's.id as item_id']);

                if ($rows->isNotEmpty()) {
                    break;
                }
            }

            if ($rows->isEmpty()) {
                return [200, [
                    'ok' => true,
                    'batch_id' => null,
                    'product' => trim($product->product_name . ($product->sap_code ? ' [' . $product->sap_code . ']' : '')),
                    'sap_code' => $product->sap_code,
                    'count' => 0,
                    'serials' => [],
                    'items' => [],
                    'message' => 'no_more_codes',
                ]];
            }

            $batchId = (string) Str::uuid();
            $now = now();
            $newItems = [];

            foreach ($rows as $row) {
                if ($row->item_id) {
                    // expired reservation of another (or the same) device: take it over
                    StationCodeItem::where('id', $row->item_id)->update([
                        'print_station_id' => $station->id,
                        'batch_id' => $batchId,
                        'reserved_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $newItems[] = [
                        'code_detail_id' => $row->id,
                        'request_code_id' => $requestCode->id,
                        'print_station_id' => $station->id,
                        'batch_id' => $batchId,
                        'serial' => (string) $row->serial,
                        'status' => StationCodeItem::RESERVED,
                        'reserved_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            foreach (array_chunk($newItems, 500) as $chunk) {
                StationCodeItem::insert($chunk);
            }

            StationBatch::create([
                'batch_id' => $batchId,
                'print_station_id' => $station->id,
                'request_code_id' => $requestCode->id,
                'requested_count' => $count,
                'given_count' => $rows->count(),
            ]);

            $url = config('print_station.verify_url');

            return [200, [
                'ok' => true,
                'batch_id' => $batchId,
                'product' => trim($product->product_name . ($product->sap_code ? ' [' . $product->sap_code . ']' : '')),
                'sap_code' => $product->sap_code,
                'count' => $rows->count(),
                'serials' => $rows->pluck('serial')->map(function ($s) { return (string) $s; })->values(),
                'items' => $rows->map(function ($r) use ($url) {
                    return [
                        'serial' => (string) $r->serial,
                        'code' => $r->final_unique_code,
                        'url' => $url . $r->final_unique_code,
                    ];
                })->values(),
            ]];
        });
    }

    /** @return array [httpStatus, body] */
    public function good(PrintStation $station, array $in, ?string $ip): array
    {
        if (StationPrintLog::where('event_id', $in['id'])->exists()) {
            return [200, ['ok' => true, 'duplicate' => true]];
        }

        return DB::transaction(function () use ($station, $in, $ip) {
            $item = $this->findItem($station, $in['serial']);
            if (!$item) {
                return [404, ['ok' => false, 'error' => 'serial_not_reserved_for_device']];
            }

            if ($item->status === StationCodeItem::GOOD) {
                $this->log($station, $in, 'good', $item, 'already_good');
                return [200, ['ok' => true, 'note' => 'already_good']];
            }

            $code = DB::table('code_details')->where('id', $item->code_detail_id)->first();
            if (!$code) {
                return [404, ['ok' => false, 'error' => 'code_not_found']];
            }

            // Same as SSGCodeController::ssg_code_printed / CodeUploader, for one code.
            if (!SSGCodeDetail::where('code', $code->final_unique_code)->exists()) {
                $ssg = new SSGCodeDetail;
                $ssg->product_id = $code->product_id;
                $ssg->serial = $code->serial;
                $ssg->code = $code->final_unique_code;
                $ssg->request_code_id = $code->request_code_id;
                $ssg->status = 0;
                $ssg->uploaded_by = $station->created_by;
                $ssg->uploaded_ip = $ip;
                $ssg->save();
            }
            DB::table('code_details')->where('id', $code->id)->update(['is_print' => 1]);

            $item->status = StationCodeItem::GOOD;
            $item->good_at = now();
            $item->save();

            $this->log($station, $in, 'good', $item, null);

            // Count progress on the request; mark PRINT COMPLETED when all are good.
            $requestCode = RequestCode::withoutGlobalScopes()->where('id', $item->request_code_id)->lockForUpdate()->first();
            if ($requestCode) {
                $requestCode->station_printed = (int) $requestCode->station_printed + 1;
                if ($requestCode->station_printed >= (int) $requestCode->total_complete) {
                    $requestCode->print_status = 2;
                }
                $requestCode->save();
            }

            return [200, ['ok' => true]];
        });
    }

    /** @return array [httpStatus, body] */
    public function bad(PrintStation $station, array $in): array
    {
        if (StationPrintLog::where('event_id', $in['id'])->exists()) {
            return [200, ['ok' => true, 'duplicate' => true]];
        }

        return DB::transaction(function () use ($station, $in) {
            $item = $this->findItem($station, $in['serial']);
            if (!$item) {
                return [404, ['ok' => false, 'error' => 'serial_not_reserved_for_device']];
            }

            if ($item->status === StationCodeItem::GOOD) {
                // Good is final: keep the code active, only record what the station said.
                $this->log($station, $in, 'bad', $item, 'already_good');
                return [200, ['ok' => true, 'note' => 'already_good']];
            }

            $item->status = StationCodeItem::BAD;
            $item->bad_count = (int) $item->bad_count + 1;
            $item->last_reason = $in['reason'];
            $item->reserved_at = now();
            $item->save();

            $this->log($station, $in, 'bad', $item, null);

            return [200, ['ok' => true]];
        });
    }

    /**
     * Which product to give codes for. Only products set for this station on the admin page are allowed.
     * One product set: sap_code is optional. Several set: the station must send sap_code.
     * @return array [product|null, [httpStatus, body]|null]
     */
    private function pickProduct(PrintStation $station, ?string $sapCode): array
    {
        $allowed = $station->products()->get(['products.id', 'products.sku', 'products.product_name', 'products.sap_code']);
        if ($allowed->isEmpty()) {
            return [null, [409, ['ok' => false, 'error' => 'no_product_assigned']]];
        }

        $sapCode = trim((string) $sapCode);
        if ($sapCode === '') {
            if ($allowed->count() > 1) {
                return [null, [422, ['ok' => false, 'error' => 'sap_code_required', 'allowed_sap_codes' => $allowed->pluck('sap_code')->values()]]];
            }
            return [$allowed->first(), null];
        }

        if (!Product::where('sap_code', $sapCode)->exists()) {
            return [null, [404, ['ok' => false, 'error' => 'sap_code_not_found']]];
        }
        $matches = $allowed->where('sap_code', $sapCode)->values();
        if ($matches->isEmpty()) {
            return [null, [403, ['ok' => false, 'error' => 'product_not_allowed', 'allowed_sap_codes' => $allowed->pluck('sap_code')->values()]]];
        }
        if ($matches->count() > 1) {
            return [null, [409, ['ok' => false, 'error' => 'sap_code_not_unique']]];
        }

        return [$matches->first(), null];
    }

    /**
     * Requests a station may take codes from: Body print, codes generated,
     * no CSV ever made (so a vendor can't have them too), not PRINT COMPLETED.
     */
    public static function stationRequestsQuery()
    {
        return RequestCode::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('print_mode', 1)
            ->where('status', 3)
            ->where('is_file_generate', 0)
            ->where(function ($q) {
                $q->whereNull('print_status')->orWhere('print_status', '!=', 2);
            });
    }

    private function findItem(PrintStation $station, string $serial): ?StationCodeItem
    {
        return StationCodeItem::where('serial', $serial)
            ->where('print_station_id', $station->id)
            ->lockForUpdate()
            ->first();
    }

    private function log(PrintStation $station, array $in, string $result, StationCodeItem $item, ?string $note): void
    {
        StationPrintLog::create([
            'event_id' => $in['id'],
            'print_station_id' => $station->id,
            'batch_id' => $in['batch_id'] ?? $item->batch_id,
            'serial' => $in['serial'],
            'code_detail_id' => $item->code_detail_id,
            'result' => $result,
            'reason' => $in['reason'] ?? null,
            'read_code' => isset($in['read_code']) ? Str::limit((string) $in['read_code'], 250, '') : null,
            'reprint' => !empty($in['reprint']) ? 1 : 0,
            'note' => $note,
            'printed_at' => !empty($in['time']) ? \Carbon\Carbon::parse($in['time']) : now(),
        ]);
    }
}
