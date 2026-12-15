<?php

namespace App\Http\Middleware;

use App\Models\PrintStation;
use Closure;
use Illuminate\Http\Request;

/**
 * Checks "Authorization: Bearer <device key>", that the caller's IP is one of the
 * station's allowed IPs, and that device_id matches that key. Key and IP must both match.
 * The station is put on the request as attribute "print_station".
 */
class PrintStationAuth
{
    public function handle(Request $request, Closure $next)
    {
        $key = $request->bearerToken();
        if (!$key) {
            return response()->json(['ok' => false, 'error' => 'missing_key'], 401);
        }

        $station = PrintStation::where('api_key_hash', PrintStation::hashKey($key))->first();
        if (!$station || (int) $station->is_active !== 1) {
            return response()->json(['ok' => false, 'error' => 'invalid_key'], 401);
        }

        // Remember who called with this key (at most once a minute, or when the IP changes),
        // so the admin page can show the IP to allow.
        $ip = (string) $request->ip();
        if ($station->last_ip !== $ip || !$station->last_seen_at || $station->last_seen_at->lt(now()->subMinute())) {
            PrintStation::where('id', $station->id)->update(['last_seen_at' => now(), 'last_ip' => $ip]);
        }

        // IP check on: key and Allowed IP must both match. Off: key + device_id only.
        if (!$station->ipAllowed($ip)) {
            return response()->json(['ok' => false, 'error' => 'ip_not_allowed', 'ip' => $ip], 403);
        }

        $deviceId = $request->input('device_id');
        if ($deviceId === null || $deviceId === '') {
            return response()->json(['ok' => false, 'error' => 'device_id_required'], 422);
        }
        if (!hash_equals((string) $station->device_id, (string) $deviceId)) {
            return response()->json(['ok' => false, 'error' => 'device_mismatch'], 403);
        }

        $request->attributes->set('print_station', $station);

        return $next($request);
    }
}
