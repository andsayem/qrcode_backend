<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Soft delete for Request Codes. Only the "Super Admin" role may delete or
 * restore. Deleting only hides the request: its codes keep verifying.
 */
class AddSoftDeleteToRequestCodes extends Migration
{
    public function up()
    {
        Schema::table('request_codes', function (Blueprint $table) {
            if (!Schema::hasColumn('request_codes', 'deleted_at')) {
                $table->softDeletes();
            }
            if (!Schema::hasColumn('request_codes', 'deleted_by')) {
                $table->unsignedBigInteger('deleted_by')->nullable();
            }
        });

        // The app already checks for a "Super Admin" role in a few views; make sure it exists.
        if (!DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->exists()) {
            DB::table('roles')->insert([
                'name' => 'Super Admin',
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        app()['cache']->forget('spatie.permission.cache');
    }

    public function down()
    {
        Schema::table('request_codes', function (Blueprint $table) {
            if (Schema::hasColumn('request_codes', 'deleted_by')) {
                $table->dropColumn('deleted_by');
            }
            if (Schema::hasColumn('request_codes', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
        // The Super Admin role is left in place: users may already hold it.
    }
}
