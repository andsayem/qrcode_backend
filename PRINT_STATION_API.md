# SSG Print & Check Station: API and setup

Every code request now has a **Print type**:

- **Sticker** (default): the old flow, unchanged. Request → Approve → Code Generator → CSV zip mailed to the vendor → "Printing Process".
- **Body print**: printed on the product body by the Print Station. Request → Approve → Code Generator, and that's all.
  No CSV and no mail are made, and the "Printing Process" button is hidden. Each code becomes active only when the station reports it good.

Product edit page has **Usual print type** (default Sticker); it pre-selects Print type on a new request for that product.

A station is set to one or more **products**, and one product can be set on several stations
(two stations never get the same code). A station takes codes only from Body print requests of its products
(codes generated, no CSV ever made, not PRINT COMPLETED), oldest request first, and moves to the next request by itself.
Sticker requests are never given to a station, so a code can't be printed twice.

## Setup
1. Check in `.env` that `DB_HOST` / `DB_DATABASE` point to the right DB.
2. Run the three migrations:
   `php artisan migrate --path=database/migrations/2026_12_13_100000_create_print_station_tables.php`
   `php artisan migrate --path=database/migrations/2026_12_13_110000_add_ip_columns_to_print_stations.php`
   `php artisan migrate --path=database/migrations/2026_12_13_120000_create_print_station_products_table.php`
   (5 new tables incl. `print_station_products`, `request_codes.print_mode`, `request_codes.station_printed`, `products.default_print_mode`,
   `print_stations.allowed_ips`, `print_stations.last_ip`; nothing existing is changed).
   On live, deploy the code and run these migrations together, or the new pages will fail.
3. `php artisan config:clear && php artisan route:clear && php artisan view:clear`
4. Admin → **Print Station** → Create: give a name, a device_id, the **Allowed IP**, and one or more products
   (only products with Usual print type = Body print are listed; with more than one, each needs its own SAP code).
   The key is shown once; put it into the station software.
   **"IP check" box** (per station, ticked by default for a new station):
   ticked: Allowed IP is required and **key and IP must both match**, or the API refuses (`ip_not_allowed`).
   not ticked: any IP works with the key (+ device_id); IPs written in the box are kept but not used; the list shows "Any IP (key only)".
   Column `print_stations.ip_check` (migration `2026_12_15_100000_add_ip_check_to_print_stations.php`, or `docs/print_station_ip_check_live.sql`).
   Several IPs: comma separated; a range like `192.168.1.0/24` also works.
   If the station reaches a live server over the internet, the server sees the factory's public IP: allow that one.
   The Print Station list shows the last IP that called with the key, to help set it.
   Who can see it: users with the `request-code-edit` permission.

Optional `.env`: `PRINT_STATION_RESERVE_MINUTES=30`, `PRINT_STATION_MAX_COUNT=1000`,
`PRINT_STATION_VERIFY_URL=https://qrc.ssgbd.com/verify/`

## API (header `Authorization: Bearer <key>`, `Accept: application/json`)

### GET /api/station/serials/next?device_id=ST-01&sap_code=1890A41MB1&count=100
`sap_code` = the product now on the line. It must be one of the products set for this station on the admin page.
If the station has only one product, `sap_code` can be left out. Codes come from that product's oldest Body print request first.
```json
{"ok":true,"batch_id":"uuid","product":"Label S BYA... [1890A41MB1]","sap_code":"1890A41MB1","count":100,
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
- For a Body print request, the old "Printing Process" button is hidden and blocked, so it can't activate everything at once.

### Errors
401 missing_key/invalid_key · 403 ip_not_allowed/device_mismatch · 422 validation/device_id_required ·
422 sap_code_required (station has several products) · 403 product_not_allowed (not one of this station's products) ·
404 sap_code_not_found · 409 sap_code_not_unique/no_product_assigned · 404 serial_not_reserved_for_device

## Quick test (curl)
```
curl -H "Authorization: Bearer KEY" -H "Accept: application/json" "http://qrcode_backend.test/api/station/serials/next?device_id=ST-01&sap_code=1890A41MB1&count=5"
curl -X POST -H "Authorization: Bearer KEY" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"id":"t1","device_id":"ST-01","batch_id":"<batch>","serial":"<serial>","result":"good","read_code":"x","reprint":false}' \
  http://qrcode_backend.test/api/station/items/good
```

## Live check before going live (read-only)
Run these on the live DB; they only read.
```sql
-- 1. code_details has what the station needs (is_print, serial, final_unique_code, request_code_id)
SHOW COLUMNS FROM code_details;
SHOW INDEX FROM code_details;            -- request_code_id index matters for "serials/next" speed

-- 2. Serial format and size
SELECT MIN(serial), MAX(serial), MAX(LENGTH(serial)) FROM code_details;

-- 3. Unprinted codes per request (what a station could take today; all are Sticker until a Body print request is made)
SELECT request_code_id, COUNT(*) AS unprinted FROM code_details WHERE is_print = 0 GROUP BY request_code_id ORDER BY request_code_id DESC LIMIT 20;

-- 4. New columns/tables must NOT exist yet (migration not run on live)
SHOW COLUMNS FROM request_codes LIKE 'print_mode';
SHOW TABLES LIKE 'print_stations';
```

## Request Code soft delete (Super Admin only)

Migration: `2026_12_13_130000_add_soft_delete_to_request_codes.php` adds `request_codes.deleted_at` and `deleted_by`, and creates the `Super Admin` role if it is missing.

- Only users with the **Super Admin** role see the **Delete request** button on the Request Code list. A popup asks for confirmation first.
- It is a soft delete only. The request row and all its codes stay in the database. The request is hidden from the list, the Code Generator and the Print Station queue. Its codes keep verifying as before.
- There is no restore button. IT support brings a request back in the database:

```sql
-- see deleted requests
SELECT id, product_id, total_no_of_code, deleted_at, deleted_by FROM request_codes WHERE deleted_at IS NOT NULL;
-- restore one
UPDATE request_codes SET deleted_at = NULL, deleted_by = NULL WHERE id = <id>;
```
