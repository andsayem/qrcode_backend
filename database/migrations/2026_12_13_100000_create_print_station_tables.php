<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SSG Print & Check Station.
 * Only NEW tables, plus small columns on request_codes and products.
 * code_details and ssg_code_details are not altered.
 */
class CreatePrintStationTables extends Migration
{
    public function up()
    {
        Schema::create('print_stations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('device_id', 64)->unique();
            $table->string('api_key_hash', 64)->unique();   // sha256 of the Bearer key
            $table->unsignedBigInteger('product_id')->nullable()->index(); // product this station prints now
            $table->tinyInteger('is_active')->default(1);
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('station_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_id', 40)->unique();
            $table->unsignedBigInteger('print_station_id')->index();
            $table->unsignedBigInteger('request_code_id')->index();
            $table->unsignedInteger('requested_count')->default(0);
            $table->unsignedInteger('given_count')->default(0);
            $table->timestamps();
        });

        // One row per code_details row that a station has touched.
        Schema::create('station_code_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('code_detail_id')->unique();
            $table->unsignedBigInteger('request_code_id');
            $table->unsignedBigInteger('print_station_id')->index();
            $table->string('batch_id', 40)->index();
            $table->string('serial', 30)->index();
            $table->string('status', 10)->default('reserved'); // reserved | good | bad
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('good_at')->nullable();
            $table->unsignedInteger('bad_count')->default(0);
            $table->string('last_reason', 20)->nullable();
            $table->timestamps();
            $table->index(['request_code_id', 'status']);
        });

        // Every good/bad report exactly as the station sent it.
        Schema::create('station_print_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 64)->unique();          // "id" from the station, makes retries safe
            $table->unsignedBigInteger('print_station_id')->index();
            $table->string('batch_id', 40)->nullable()->index();
            $table->string('serial', 30)->index();
            $table->unsignedBigInteger('code_detail_id')->nullable();
            $table->string('result', 10);                      // good | bad
            $table->string('reason', 20)->nullable();          // no_read | wrong_code
            $table->string('read_code', 255)->nullable();
            $table->tinyInteger('reprint')->default(0);
            $table->string('note', 50)->nullable();            // e.g. already_good
            $table->timestamp('printed_at')->nullable();       // "time" from the station
            $table->timestamps();
        });

        Schema::table('request_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('request_codes', 'print_mode')) {
                $table->tinyInteger('print_mode')->default(0); // 0 = Sticker (vendor CSV, old flow), 1 = Body print (Station)
            }
            if (!Schema::hasColumn('request_codes', 'station_printed')) {
                $table->unsignedInteger('station_printed')->default(0);
            }
        });

        // Pre-selects "Print type" when a new request is made for this product.
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'default_print_mode')) {
                $table->tinyInteger('default_print_mode')->default(0);
            }
        });
    }

    public function down()
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'default_print_mode')) {
                $table->dropColumn('default_print_mode');
            }
        });
        Schema::table('request_codes', function (Blueprint $table) {
            if (Schema::hasColumn('request_codes', 'station_printed')) {
                $table->dropColumn('station_printed');
            }
            if (Schema::hasColumn('request_codes', 'print_mode')) {
                $table->dropColumn('print_mode');
            }
        });
        Schema::dropIfExists('station_print_logs');
        Schema::dropIfExists('station_code_items');
        Schema::dropIfExists('station_batches');
        Schema::dropIfExists('print_stations');
    }
}
