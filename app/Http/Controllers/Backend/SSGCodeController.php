<?php

namespace App\Http\Controllers\Backend;


use App\Repositories\CodeUploader;
use Illuminate\Http\Request;
use App\Models\SSGCodeDetail;
use App\Models\Product;
use App\Models\CodeDetail;
use App\Models\CodeVerifyLog;
use App\Models\RequestCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Rap2hpoutre\FastExcel\FastExcel;

class SSGCodeController extends Controller
{

    public function index(Request $request)
    {
        abort_unless(auth()->user()->can('request-code-list'), 403);

        $ssgcodes = $this->ssgcodeFilterProcess($request);

        if ((int)$request->status === 2) {
            $ssgcodes->orderByDesc('updated_at')
                ->orderByDesc('id');
        } else {
            // id as tie-breaker keeps page order stable
            $ssgcodes->orderByDesc('total_used')
                ->orderByDesc('id');
        }

        $ssgcodes = $ssgcodes->simplePaginate(25)->appends($request->query());

        // Unique attempt count per code: same mobile + IP on the same day counts once
        $uniqueCounts = [];
        $codes = $ssgcodes->pluck('code')->filter()->values();
        if ($codes->isNotEmpty()) {
            $uniqueCounts = CodeVerifyLog::whereIn('code', $codes)
                ->groupBy('code')
                ->select('code', DB::raw("COUNT(DISTINCT COALESCE(mobile_no, ''), COALESCE(requested_ip, ''), DATE(created_at)) as unique_count"))
                ->pluck('unique_count', 'code')
                ->toArray();
        }

        // Product dropdown: "SKU [SAP Code] (Product Name)" — includes inactive products since their codes still exist
        $products = Product::select(DB::raw('concat(sku, if(sap_code is null or sap_code = "", "", concat(" [", sap_code, "]")), " (", product_name, ")") as label'), 'id')
            ->orderBy('sku', 'asc')
            ->pluck('label', 'id')
            ->toArray();

        // "Printed By": which Print Station printed (and checked) each code. Empty for sticker (vendor) codes.
        $printedBy = [];
        $stationOptions = [];
        if (Schema::hasTable('station_code_items')) {
            $serials = $ssgcodes->pluck('serial')->filter()->map(function ($s) { return (string) $s; })->values();
            if ($serials->isNotEmpty()) {
                $printedBy = DB::table('station_code_items as s')
                    ->join('print_stations as p', 'p.id', '=', 's.print_station_id')
                    ->whereIn('s.serial', $serials)
                    ->where('s.status', 'good')
                    ->pluck('p.name', 's.serial')
                    ->toArray();
            }
            $stationOptions = DB::table('print_stations')->orderBy('name')->pluck('name', 'id')->toArray();
        }

        return view('backend.ssgcode.index', [
            'ssgcodes' => $ssgcodes,
            'products' => $products,
            'uniqueCounts' => $uniqueCounts,
            'printedBy' => $printedBy,
            'stationOptions' => $stationOptions,
        ]);
    }

    public function ssgcodeFilterProcess(Request $request)
    {
        $query = SSGCodeDetail::query()
            ->select([
                'id',
                'product_id',
                'uploaded_by',
                'serial',
                'code',
                'status',
                'total_used',
                'uploaded_ip',
                'mobile',
                'address',
                'lat',
                'long',
                'updated_at',
            ])
            ->with([
                'product:id,sku,product_name,sap_code',
                'uploader:id,name',
            ]);

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->filled('sap_code')) {
            // Resolve matching product ids first (small table) to keep the large code table query index-friendly
            $productIds = Product::where('sap_code', 'like', '%' . $request->sap_code . '%')->pluck('id');
            $query->whereIn('product_id', $productIds);
        }

        if ($request->filled('code')) {
            $query->where('code', $request->code);
            // অথবা partial search লাগলে:
            // $query->where('code', 'like', $request->code.'%');
        }

        if ($request->filled('serial')) {
            $query->where('serial', $request->serial);
        }

        if ($request->filled('mobile')) {
            $query->where('mobile', $request->mobile);
        }

        if ($request->filled('print_station_id')) {
            $query->whereIn('serial', function ($q) use ($request) {
                $q->select('serial')
                    ->from('station_code_items')
                    ->where('print_station_id', $request->print_station_id)
                    ->where('status', 'good');
            });
        }

        if ($request->filled('status')) {
            if ((int)$request->status === 2) {
                $query->where('total_used', '>', 1);
            } else {
                $query->where('status', $request->status);
            }
        }

        return $query;
    }
    public function scanLogs($id, Request $request)
    {
        abort_unless(auth()->user()->can('request-code-list'), 403);

        $ssgcode = SSGCodeDetail::with('product:id,sku,product_name')->findOrFail($id);

        // Same mobile + IP on the same day = one attempt; show only the latest row of each group.
        // (code_id is never populated in code_verify_logs, so match on code only — keeps the code index usable.)
        $groups = CodeVerifyLog::where('code', $ssgcode->code)
            ->select(DB::raw('MAX(id) as id'), DB::raw('COUNT(*) as attempts'))
            ->groupBy(DB::raw("COALESCE(mobile_no, ''), COALESCE(requested_ip, ''), DATE(created_at)"))
            ->orderByDesc('id')
            ->paginate(20);

        $rows = CodeVerifyLog::with('product:id,sku,product_name')
            ->whereIn('id', $groups->pluck('id'))
            ->get()
            ->keyBy('id');

        $attempts = $groups->pluck('attempts', 'id');
        $logs = $groups->setCollection(
            $groups->getCollection()->map(function ($g) use ($rows, $attempts) {
                $log = $rows[$g->id];
                $log->attempts = $attempts[$g->id];
                return $log;
            })
        );

        $totalAttempts = CodeVerifyLog::where('code', $ssgcode->code)->count();

        return view('backend.ssgcode.scan-logs', [
            'ssgcode' => $ssgcode,
            'logs' => $logs,
            'totalAttempts' => $totalAttempts,
        ]);
    }

    public function verifiedProduct(Request $request)
    {
        abort_unless(auth()->user()->can('request-code-list'), 403);

        $ssgcodes = SSGCodeDetail::query()
            ->select([
                'id',
                'product_id',
                'uploaded_by',
                'serial',
                'code',
                'status',
                'total_used',
                'uploaded_ip',
                'mobile',
                'address',
                'lat',
                'long',
                'updated_at',
            ])
            ->with([
                'product:id,sku,product_name',
                'uploader:id,name',
                'user',
                'user.technician',
            ])
            ->whereHas('user');
        // ->where('total_used', 1);

        if ($request->filled('code')) {
            // Exact search (recommended)
            $ssgcodes->where('code', $request->code);

            // যদি partial search লাগে
            // $ssgcodes->where('code', 'like', $request->code.'%');
        }

        if ($request->filled('serial')) {
            $ssgcodes->where('serial', $request->serial);

            // অথবা
            // $ssgcodes->where('serial', 'like', $request->serial.'%');
        }

        if ($request->filled('mobile')) {
            $ssgcodes->where('mobile', $request->mobile);

            // অথবা
            // $ssgcodes->where('mobile', 'like', $request->mobile.'%');
        }

        $data['ssgcodes'] = $ssgcodes
            ->orderByDesc('total_used')
            ->limit(100)
            ->get();

        return view('backend.ssgcode.verified-product', $data);
    }


    /*public function ssg_code_upload(SSGCodeUploadRequest $request)
    {
        $file = request()->file('csv_file');
        $fileName = $file->getClientOriginalName();
        $file->move(public_path('/'), $fileName);

        $data = (new FastExcel)->import($fileName, function ($item) {

            return $item;
        });

        unlink(public_path('/' . $fileName));

        if ($data->count() == 0) {

            return back()->withInput()->with('fail', ['No Data']);
        }

        if (!(isset($data[0]['Serial']) && isset($data[0]['Unique Code']))) {

            return back()->withInput()->with('fail', ['Invalid Data Set']);
        }

        $uploader_id = Auth::user()->id;
        $uploader_ip = \Request::ip();
        foreach ($data as $key => $item) {
            $CodeDetail = CodeDetail::where('serial', $item['Serial'])->first();
            if (!isset($CodeDetail)) {

                return back()->withInput()->with('fail', ['Something went wrong. Please try again later.']);
            }

            if ($CodeDetail->serial == $item['Serial'] && $CodeDetail->final_unique_code == $item['Unique Code']) {
                $ssg_code_detail = [
                    'product_id' => $CodeDetail->product_id,
                    'serial' => $CodeDetail->serial,
                    'code' => $CodeDetail->final_unique_code,
                    'status' => 0,
                    'uploaded_by' => $uploader_id,
                    'uploaded_ip' => $uploader_ip,
                ];

                try {
                    DB::beginTransaction();
                    SSGCodeDetail::create($ssg_code_detail);
                    DB::commit();

                    return back()->with('success', ['Successfully uploaded']);
                } catch (\Exception $e) {
                    DB::rollback();
                    report($e);

                    return back()->with('success', ['Successfully uploaded. But some data was either duplicated or something went wrong!']);
                }
            }
        }
    }*/
    public function ssg_code_printed($id, Request $request)
    {

        // use App\Models\SSGCodeDetail;
        // use App\Models\CodeDetail;
        $uploaded_by = auth()->user()->id;
        $uploaded_ip = \Request::ip();

        // CodeDetail::where('is_print',0)
        // ->where('request_code_id',$id)
        // ->orderBy('id','ASC')
        // ->limit(10)
        // ->update(['is_print' => 1]);
        // exit();
        $requestcoderesult = RequestCode::find($id);

        if (!$requestcoderesult) {
            //report('no code available for process'); 
            return back()->withInput()->with('fail', ['Request not found']);
        }

        // Print Station requests are activated one by one by the station, never all at once here.
        if ((int) ($requestcoderesult->print_mode ?? 0) === 1) {
            return back()->withInput()->with('fail', ['This request is printed by Print Station. Codes become active when the station reports them good.']);
        }

        $dataResult = CodeDetail::select(
            'id',
            'product_id',
            'serial',
            'final_unique_code as code',
        )
            ->where('is_print', 0)
            ->where('request_code_id', $id)
            ->orderBy('id', 'ASC')
            ->limit(1200000)
            ->get();

        foreach ($dataResult as $key => $value) {
            $insertData  = array(
                'product_id' => $value->product_id,
                'serial' => $value->serial,
                'code' => $value->code,
                'request_code_id' => $id,
                'status' =>  0,
                'uploaded_by' => $uploaded_by,
                'uploaded_ip' => $uploaded_ip,
            );

            try {
                DB::beginTransaction();
                $ssgCode =  SSGCodeDetail::where('code', $value->code)->exists();

                if (!$ssgCode) {
                    SSGCodeDetail::insert($insertData);
                }
                CodeDetail::where('is_print', 0)
                    ->where('id', $value->id)
                    ->update(['is_print' => 1]);
                DB::commit();
            } catch (\Exception $e) {
                //dd($e);
                DB::rollback();
                continue;
                //return redirect()->back()->with('fail', ['Something went wrong. Please try again later.']);
            }
        }

        if (count($dataResult) > 0) {
            RequestCode::where('id', $id)->update(['print_status' => 2]);
        }
        return redirect()->back()->with('success', ['Successfully uploaded ' . count($dataResult)  . ' rows']);


        //     foreach ($dataResult as $key => $item) {
        //         # code...

        //     try {
        //         DB::beginTransaction(); 
        //         // $codeDetails = CodeDetail::where('serial', $this->inputs['serial'])
        //         // ->where('final_unique_code', $this->inputs['code']) 
        //         // ->first();
        //         if ($codeDetails ) {
        //             $codeDetails->is_print = 1;
        //             $codeDetails->save(); 

        //             CodeDetail::->where('id', 3)
        //             ->update(['title' => "Updated Title"]);

        //             $code = new SSGCodeDetail;
        //             $code->product_id = $codeDetails->product_id ?? null;
        //             $code->serial = $this->inputs['serial'];
        //             $code->code = $this->inputs['code'];
        //             $code->status = 0;
        //             $code->uploaded_by = auth()->user()->id;
        //             $code->uploaded_ip = \Request::ip();
        //             $code->save();

        //         }

        //         DB::commit();

        //     } catch (\Exception $e) {
        //         DB::rollback();
        //         report($e);
        //         $this->has_error = true;
        //         $this->errorMessages[] = $e->getMessage();
        //     }
        // }

        // print_r($id);

        // exit();

    }

    public function ssg_code_upload(Request $request)
    {
        // ini_set('max_execution_time', -1); // unlimited mins
        // ini_set('memory_limit', '500024M'); // 5024 MB
        // dd($request->csv_file->getClientOriginalName());

        if ($request->hasFile('csv_file')) {
            $extension = File::extension($request->csv_file->getClientOriginalName());
            if (!in_array($extension, ["xlsx", "xls", "csv"])) {
                return redirect()->back()->withErrors('The file must be a file of type: csv, xlsx, xls.');
            }
        } else {

            return redirect()->back()->withErrors('No file selected');
        }

        try {
            if ($request->hasFile('csv_file')) {


                $newFileName = Str::random(64) . '.' . $request->file('csv_file')->getClientOriginalExtension();
                $path = $request->file('csv_file')->storeAs('code_upload_dir', $newFileName, 'local');

                $contents = [];

                (new FastExcel)->import(storage_path() . '/app/' . $path, function ($line) use (&$contents, &$monthYear) {

                    $contents[] = [
                        'serial' => $line['Serial'],
                        'code' => $line['Unique Code'],
                    ];
                });

                $failedList = 0;
                //$failedList = [];
                if (count($contents) <= 3000000) {


                    foreach ($contents as $content) {
                        $pu = new CodeUploader($content);
                        if ($pu->hasErrors()) {
                            //$failedList = $contents + $pu->getErrors();
                            $failedList += 1;
                        }

                        // try {
                        //     DB::beginTransaction();

                        //         $codeDetails = CodeDetail::where('serial',$content['serial'])
                        //         ->where('is_print',0)
                        //         ->first(); 
                        //         if ($codeDetails) {
                        //             $codeDetails->is_print = 1;
                        //             $codeDetails->save(); 

                        //             $code = new SSGCodeDetail; 
                        //             $code->product_id = $codeDetails->product_id ?? null;
                        //             $code->serial = $content['serial'];
                        //             $code->code = $content['code'];
                        //             $code->status = 0;
                        //             $code->uploaded_by = auth()->user()->id;
                        //             $code->uploaded_ip = \Request::ip();

                        //             $code->save(); 

                        //             $failedList += 1;
                        //         //     //$failedList = $contents + $pu->getErrors();
                        //         //     $failedList += 1;

                        //         }

                        //         DB::commit();

                        //     } catch (\Exception $e) {
                        //         DB::rollback();
                        //         report($e);
                        //         $this->has_error = true;
                        //         $this->errorMessages[] = $e->getMessage();
                        //     } 

                        //dd($content['serial']);

                        // $pu = new CodeUploader($content);
                        // if ($pu->hasErrors()) {
                        //     //$failedList = $contents + $pu->getErrors();
                        //     $failedList += 1;
                        // }
                    }
                } else {

                    return redirect()->back()->with('fail', ['Max upload 200000 rows']);
                }

                /*$failedListFile = collect($failedList);
                if (count($failedListFile) > 0) {
                    \Log::error($failedListFile);

                    if (isset($newFileName) && file_exists(storage_path('/app/code_upload_dir/' . $newFileName))) {
                        unlink(storage_path('/app/code_upload_dir/' . $newFileName));
                    }
                    return (new FastExcel($failedListFile))->download('code_upload_failed_data' . time() . '.xlsx');
                }*/
            }

            if (isset($newFileName) && file_exists(storage_path('/app/code_upload_dir/' . $newFileName))) {
                unlink(storage_path('/app/code_upload_dir/' . $newFileName));
            }

            return redirect()->back()->with('success', ['Successfully uploaded ' . (count($contents) - $failedList) . ' rows']);
        } catch (\Exception $e) {

            dd($e);
            Log::error($e);

            return redirect()->back()->with('fail', ['Something went wrong. Please try again later.']);
        }
    }

    public function codeSampleFile()
    {
        $list = collect([
            [
                'Serial' => '20211200000008',
                'Unique Code' => 'MK6385V3540985',
            ],
            [
                'Serial' => '20211200000009',
                'Unique Code' => 'MK6385V3540982',
            ]
        ]);

        return (new FastExcel($list))->download('code-upload-sample-' . time() . '.xlsx');
    }
}
