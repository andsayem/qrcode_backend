<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StationPrintLog extends Model
{
    protected $table = 'station_print_logs';
    protected $guarded = ['id'];
    protected $casts = ['printed_at' => 'datetime'];

    public function station()
    {
        return $this->belongsTo(PrintStation::class, 'print_station_id', 'id');
    }
}
