<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintStation extends Model
{
    protected $table = 'print_stations';
    protected $guarded = ['id'];
    protected $hidden = ['api_key_hash'];
    protected $casts = ['last_seen_at' => 'datetime'];

    public static function hashKey(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }
}
