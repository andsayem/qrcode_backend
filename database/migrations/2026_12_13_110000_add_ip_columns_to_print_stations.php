<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Print Station: a call is accepted only when both the key and the caller's IP match.
 */
class AddIpColumnsToPrintStations extends Migration
{
    public function up()
    {
        Schema::table('print_stations', function (Blueprint $table) {
            if (!Schema::hasColumn('print_stations', 'allowed_ips')) {
                $table->string('allowed_ips', 500)->nullable()->after('api_key_hash'); // comma separated, IP or CIDR
            }
            if (!Schema::hasColumn('print_stations', 'last_ip')) {
                $table->string('last_ip', 45)->nullable()->after('last_seen_at');  // last IP that called with this key
            }
        });
    }

    public function down()
    {
        Schema::table('print_stations', function (Blueprint $table) {
            foreach (['allowed_ips', 'last_ip'] as $col) {
                if (Schema::hasColumn('print_stations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
}
