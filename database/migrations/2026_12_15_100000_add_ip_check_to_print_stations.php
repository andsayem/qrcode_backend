<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per station "IP check" switch. 1 = key and Allowed IP must both match, 0 = key + device_id only.
 * Stations that already have an Allowed IP keep the check on; the rest start with it off.
 */
class AddIpCheckToPrintStations extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('print_stations', 'ip_check')) {
            Schema::table('print_stations', function (Blueprint $table) {
                $table->tinyInteger('ip_check')->default(1)->after('allowed_ips');
            });
            DB::table('print_stations')
                ->where(function ($q) {
                    $q->whereNull('allowed_ips')->orWhere('allowed_ips', '');
                })
                ->update(['ip_check' => 0]);
        }
    }

    public function down()
    {
        if (Schema::hasColumn('print_stations', 'ip_check')) {
            Schema::table('print_stations', function (Blueprint $table) {
                $table->dropColumn('ip_check');
            });
        }
    }
}
