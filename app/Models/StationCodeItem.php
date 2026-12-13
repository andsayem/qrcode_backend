<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StationCodeItem extends Model
{
    const RESERVED = 'reserved';
    const GOOD = 'good';
    const BAD = 'bad';

    protected $table = 'station_code_items';
    protected $guarded = ['id'];
    protected $casts = ['reserved_at' => 'datetime', 'good_at' => 'datetime'];
}
