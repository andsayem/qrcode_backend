-- =====================================================================
-- SSG Print Station + Request Code soft delete: SQL for LIVE
-- Same result as these 4 Laravel migrations (run in this order):
--   2026_12_13_100000_create_print_station_tables
--   2026_12_13_110000_add_ip_columns_to_print_stations
--   2026_12_13_120000_create_print_station_products_table
--   2026_12_13_130000_add_soft_delete_to_request_codes
-- Made from the dev database schema (13-12-2026). Works on MySQL 5.7/8 and MariaDB.
--
-- HOW TO USE
--   0. Take a backup of the live database first.
--   1. Run STEP 0 (checks). Every result must be 0 / empty. If not, stop and ask.
--   2. Put the site in maintenance (php artisan down), deploy the code.
--   3. Run STEP 1 to STEP 5 once, top to bottom.
--   4. php artisan optimize:clear   and   php artisan up
-- The ALTER TABLE lines must run only once (a second run gives "Duplicate column").
-- =====================================================================


-- ---------------------------------------------------------------------
-- STEP 0: checks (read only). All must return 0 or nothing.
-- ---------------------------------------------------------------------
SET NAMES utf8mb4;
SELECT COUNT(*) AS already_run FROM migrations WHERE migration LIKE '2026_12_13_1%';
SHOW TABLES LIKE 'print_station%';
SHOW TABLES LIKE 'station_%';
SHOW COLUMNS FROM request_codes LIKE 'print_mode';
SHOW COLUMNS FROM request_codes LIKE 'station_printed';
SHOW COLUMNS FROM request_codes LIKE 'deleted_at';
SHOW COLUMNS FROM request_codes LIKE 'deleted_by';
SHOW COLUMNS FROM products LIKE 'default_print_mode';


-- ---------------------------------------------------------------------
-- STEP 1: new tables (migrations 100000, 110000, 120000)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `print_stations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `device_id` varchar(64) NOT NULL,
  `api_key_hash` varchar(64) NOT NULL,
  `allowed_ips` varchar(500) DEFAULT NULL,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `last_ip` varchar(45) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `print_stations_device_id_unique` (`device_id`),
  UNIQUE KEY `print_stations_api_key_hash_unique` (`api_key_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `station_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` varchar(40) NOT NULL,
  `print_station_id` bigint(20) unsigned NOT NULL,
  `request_code_id` bigint(20) unsigned NOT NULL,
  `requested_count` int(10) unsigned NOT NULL DEFAULT 0,
  `given_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `station_batches_batch_id_unique` (`batch_id`),
  KEY `station_batches_print_station_id_index` (`print_station_id`),
  KEY `station_batches_request_code_id_index` (`request_code_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `station_code_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code_detail_id` bigint(20) unsigned NOT NULL,
  `request_code_id` bigint(20) unsigned NOT NULL,
  `print_station_id` bigint(20) unsigned NOT NULL,
  `batch_id` varchar(40) NOT NULL,
  `serial` varchar(30) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'reserved',
  `reserved_at` timestamp NULL DEFAULT NULL,
  `good_at` timestamp NULL DEFAULT NULL,
  `bad_count` int(10) unsigned NOT NULL DEFAULT 0,
  `last_reason` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `station_code_items_code_detail_id_unique` (`code_detail_id`),
  KEY `station_code_items_request_code_id_status_index` (`request_code_id`,`status`),
  KEY `station_code_items_print_station_id_index` (`print_station_id`),
  KEY `station_code_items_batch_id_index` (`batch_id`),
  KEY `station_code_items_serial_index` (`serial`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `station_print_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` varchar(64) NOT NULL,
  `print_station_id` bigint(20) unsigned NOT NULL,
  `batch_id` varchar(40) DEFAULT NULL,
  `serial` varchar(30) NOT NULL,
  `code_detail_id` bigint(20) unsigned DEFAULT NULL,
  `result` varchar(10) NOT NULL,
  `reason` varchar(20) DEFAULT NULL,
  `read_code` varchar(255) DEFAULT NULL,
  `reprint` tinyint(4) NOT NULL DEFAULT 0,
  `note` varchar(50) DEFAULT NULL,
  `printed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `station_print_logs_event_id_unique` (`event_id`),
  KEY `station_print_logs_print_station_id_index` (`print_station_id`),
  KEY `station_print_logs_batch_id_index` (`batch_id`),
  KEY `station_print_logs_serial_index` (`serial`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `print_station_products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `print_station_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `print_station_products_print_station_id_product_id_unique` (`print_station_id`,`product_id`),
  KEY `print_station_products_product_id_index` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------
-- STEP 2: new columns on existing tables (migrations 100000, 130000)
-- Every existing row gets print_mode = 0 (Sticker), so the old flow is unchanged.
-- ---------------------------------------------------------------------
ALTER TABLE `request_codes`
  ADD COLUMN `print_mode` tinyint(4) NOT NULL DEFAULT 0,
  ADD COLUMN `station_printed` int(10) unsigned NOT NULL DEFAULT 0,
  ADD COLUMN `deleted_at` timestamp NULL DEFAULT NULL,
  ADD COLUMN `deleted_by` bigint(20) unsigned DEFAULT NULL;

ALTER TABLE `products`
  ADD COLUMN `default_print_mode` tinyint(4) NOT NULL DEFAULT 0;


-- ---------------------------------------------------------------------
-- STEP 3: "Super Admin" role (only if it does not exist yet). Nobody gets it here.
-- ---------------------------------------------------------------------
INSERT INTO `roles` (`name`, `guard_name`, `created_at`, `updated_at`)
SELECT 'Super Admin', 'web', NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'Super Admin' AND `guard_name` = 'web');


-- ---------------------------------------------------------------------
-- STEP 4: tell Laravel these 4 migrations have run (so "php artisan migrate" skips them)
-- ---------------------------------------------------------------------
SET @batch := (SELECT IFNULL(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_13_100000_create_print_station_tables', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_13_100000_create_print_station_tables');
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_13_110000_add_ip_columns_to_print_stations', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_13_110000_add_ip_columns_to_print_stations');
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_13_120000_create_print_station_products_table', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_13_120000_create_print_station_products_table');
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_13_130000_add_soft_delete_to_request_codes', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_13_130000_add_soft_delete_to_request_codes');


-- ---------------------------------------------------------------------
-- STEP 5: check
-- ---------------------------------------------------------------------
SELECT migration, batch FROM migrations WHERE migration LIKE '2026_12_13_1%';
SELECT COUNT(*) AS sticker_requests FROM request_codes WHERE print_mode = 0;
SELECT id, name FROM roles WHERE name = 'Super Admin';
-- After deploy: php artisan optimize:clear  (also clears the role/permission cache)


-- =====================================================================
-- ROLLBACK (only if you must undo, before any station is used)
-- =====================================================================
-- ALTER TABLE `products` DROP COLUMN `default_print_mode`;
-- ALTER TABLE `request_codes` DROP COLUMN `deleted_by`, DROP COLUMN `deleted_at`, DROP COLUMN `station_printed`, DROP COLUMN `print_mode`;
-- DROP TABLE IF EXISTS `print_station_products`, `station_print_logs`, `station_code_items`, `station_batches`, `print_stations`;
-- DELETE FROM `migrations` WHERE migration LIKE '2026_12_13_1%';
-- (The Super Admin role is left: users may already hold it.)
