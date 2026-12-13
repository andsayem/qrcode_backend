<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Print Station: one station can print several products, and one product can be printed on several stations.
 * Replaces print_stations.product_id with a station <-> product table.
 */
class CreatePrintStationProductsTable extends Migration
{
    public function up()
    {
        Schema::create('print_station_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('print_station_id');
            $table->unsignedBigInteger('product_id')->index();
            $table->timestamps();
            $table->unique(['print_station_id', 'product_id']);
        });

        if (Schema::hasColumn('print_stations', 'product_id')) {
            $now = now();
            foreach (DB::table('print_stations')->whereNotNull('product_id')->get(['id', 'product_id']) as $s) {
                DB::table('print_station_products')->insert([
                    'print_station_id' => $s->id, 'product_id' => $s->product_id, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            Schema::table('print_stations', function (Blueprint $table) {
                $table->dropIndex(['product_id']);
                $table->dropColumn('product_id');
            });
        }
    }

    public function down()
    {
        if (!Schema::hasColumn('print_stations', 'product_id')) {
            Schema::table('print_stations', function (Blueprint $table) {
                $table->unsignedBigInteger('product_id')->nullable()->index();
            });
        }
        Schema::dropIfExists('print_station_products');
    }
}
