<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\IpUtils;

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

    /** "192.168.1.10, 10.0.0.0/24" -> ['192.168.1.10', '10.0.0.0/24'] */
    public static function parseIps(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $value))));
    }

    /** "IP check" box: on = key and Allowed IP must both match, off = key + device_id only. */
    public function ipCheckOn(): bool
    {
        return (int) $this->ip_check === 1;
    }

    /** True when the IP check is off, or the IP is one of the allowed IPs (or inside an allowed CIDR range). */
    public function ipAllowed(string $ip): bool
    {
        if (!$this->ipCheckOn()) {
            return true;
        }
        $allowed = self::parseIps($this->allowed_ips);

        return $ip !== '' && !empty($allowed) && IpUtils::checkIp($ip, $allowed);
    }

    /** Products this station may print (one station: many products; one product: many stations). */
    public function products()
    {
        return $this->belongsToMany(Product::class, 'print_station_products', 'print_station_id', 'product_id')->withTimestamps();
    }
}
