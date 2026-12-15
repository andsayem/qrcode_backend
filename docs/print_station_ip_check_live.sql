-- SSG Print Station: "IP check" checkbox (migration 2026_12_15_100000_add_ip_check_to_print_stations)
-- Run once on live, after print_station_live.sql. Works on MySQL and MariaDB.
SET NAMES utf8mb4;

-- Check: must return nothing
SHOW COLUMNS FROM print_stations LIKE 'ip_check';

-- 1 = key and Allowed IP must both match, 0 = key + device_id only
ALTER TABLE `print_stations` ADD COLUMN `ip_check` tinyint(4) NOT NULL DEFAULT 1 AFTER `allowed_ips`;

-- Stations without an Allowed IP start with the check off
UPDATE `print_stations` SET `ip_check` = 0 WHERE `allowed_ips` IS NULL OR `allowed_ips` = '';

-- Tell Laravel the migration has run
SET @batch := (SELECT IFNULL(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_15_100000_add_ip_check_to_print_stations', @batch
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_15_100000_add_ip_check_to_print_stations');

-- Result
SELECT id, name, allowed_ips, ip_check FROM print_stations;

-- Rollback (only if needed):
-- ALTER TABLE `print_stations` DROP COLUMN `ip_check`;
-- DELETE FROM `migrations` WHERE migration = '2026_12_15_100000_add_ip_check_to_print_stations';
