# SSG Print & Check Station: API and setup

The old flow (Request Code → Code Generator → CSV → "Printing Process" / CSV upload) still works as before.
The Station flow is only used for a request that has been assigned to a station.

## Setup (local/dev DB only)
1. Check in `.env` that `DB_HOST` / `DB_DATABASE` point to the **dev** DB, not live.
2. `php artisan migrate --path=database/migrations/2026_12_13_100000_create_print_station_tables.php`
3. `php artisan config:clear && php artisan route:clear`
4. Admin → **Print Station** → Create: give a name and a device_id, and choose the request to print.
   The key is shown once; put it into the station software.
   Who can see it: users with the `request-code-edit` permission.

Optional `.env`: `PRINT_STATION_RESERVE_MINUTES=30`, `PRINT_STATION_MAX_COUNT=1000`,
`PRINT_STATION_VERIFY_URL=https://qrc.ssgbd.com/verify/`

## API (header `Authorization: Bearer <key>`, `Accept: application/json`)

### GET /api/station/serials/next?device_id=ST-01&count=100
```json
{"ok":true,"batch_id":"uuid","product":"BR (MCB)","count":100,
 "serials":["20261200000001", "..."],
 "items":[{"serial":"20261200000001","code":"BR...","url":"https://qrc.ssgbd.com/verify/BR..."}]}
```
The codes stay reserved for this device for 30 minutes. A code that gets no good/bad report by then goes back to the pool.
When nothing is left: `count:0, message:"no_more_codes"`.

### POST /api/station/items/good
```json
{"id":"evt-uuid","device_id":"ST-01","batch_id":"uuid","serial":"20261200000001",
 "result":"good","read_code":"https://qrc.ssgbd.com/verify/BR...","reprint":false,"time":"2026-12-13T10:00:00+06:00"}
```
→ `{"ok":true}`. The code goes into `ssg_code_details`, gets `is_print=1`, and from then on `/verify` accepts it.

### POST /api/station/items/bad
Same body, plus `"reason":"no_read"` or `"wrong_code"`. → `{"ok":true}`. The code stays inactive. After a reprint, report good for the same serial.

### Rules
- If the same `id` arrives twice, nothing changes the second time: `{"ok":true,"duplicate":true}`. Retries are safe.
- Good is final. If a bad report comes after good, it is only logged (`note: already_good`).
- To send many results at once: `{"device_id":"ST-01","items":[{...},{...}]}` → `{"ok":true,"results":[...]}`.
- Once every code of the request is good, the request becomes PRINT COMPLETED.
- For a Station-mode request, the old "Printing Process" button is blocked, so it can't activate everything at once.

### Errors
401 missing_key/invalid_key · 403 device_mismatch · 422 validation/device_id_required ·
409 no_request_assigned/request_not_ready/request_not_station_mode · 404 serial_not_reserved_for_device

## Quick test (curl)
```
curl -H "Authorization: Bearer KEY" -H "Accept: application/json" "http://qrcode_backend.test/api/station/serials/next?device_id=ST-01&count=5"
curl -X POST -H "Authorization: Bearer KEY" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"id":"t1","device_id":"ST-01","batch_id":"<batch>","serial":"<serial>","result":"good","read_code":"x","reprint":false}' \
  http://qrcode_backend.test/api/station/items/good
```
