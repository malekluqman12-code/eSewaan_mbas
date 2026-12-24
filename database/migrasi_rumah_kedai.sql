-- ============================================================================
-- eSewaan MBAS — Migrasi: lokasi Rumah Kedai MBAS (skop client)
--
-- 1. Tambah 2 medan pada jadual `locations` (ALTER ADD COLUMN sahaja; data sedia ada tidak diubah):
--      is_rumah_kedai  1 = lokasi Rumah Kedai MBAS (dipaparkan dalam modul Cari Lot)
--      total_units     jumlah unit mengikut dokumen client (NULL = belum disahkan)
-- 2. Masukkan 9 lokasi Rumah Kedai berdasarkan dokumen asal client (jumlah inventori 293 unit).
--    Jumlah unit BUKAN bilangan unit kosong. Nombor lot belum diterima daripada MBAS.
--
-- Selamat dijalankan berulang kali (medan & lokasi yang sudah wujud dilangkau).
-- Guna: mysql -uroot NAMA_DATABASE < database/migrasi_rumah_kedai.sql
-- ============================================================================

SET @db := DATABASE();

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'locations' AND COLUMN_NAME = 'is_rumah_kedai') = 0,
    "ALTER TABLE `locations` ADD COLUMN `is_rumah_kedai` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = lokasi Rumah Kedai MBAS' AFTER `zone`",
    'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'locations' AND COLUMN_NAME = 'total_units') = 0,
    "ALTER TABLE `locations` ADD COLUMN `total_units` smallint unsigned DEFAULT NULL COMMENT 'Jumlah unit ikut dokumen client (NULL = belum disahkan)' AFTER `is_rumah_kedai`",
    'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 9 lokasi Rumah Kedai (dokumen client). Alamat belum diterima daripada MBAS.
INSERT INTO `locations` (`code`, `name`, `zone`, `is_rumah_kedai`, `total_units`, `status`)
SELECT v.code, v.name, 'Rumah Kedai', 1, v.units, 'active'
  FROM (
        SELECT 'RK-01' AS code, 'Medan Bendahara' AS name, 24 AS units
  UNION SELECT 'RK-02', 'Medan Kota', 36
  UNION SELECT 'RK-03', 'Medan Raja', 38
  UNION SELECT 'RK-04', 'Medan Putra', 36
  UNION SELECT 'RK-05', 'Medan Langgar', 16
  UNION SELECT 'RK-06', 'Rumah Kedai Peremba', 72
  UNION SELECT 'RK-07', 'Kiosk Perhentian Bas Kota Sarang Semut (Ekspress)', 4
  UNION SELECT 'RK-08', 'Gerai Perhentian Bas Kota Sarang Semut (Ekspress)', 4
  UNION SELECT 'RK-09', 'Kiosk Escalator Pekan Rabu', NULL      -- jumlah unit perlu disahkan dengan client
       ) v
 WHERE NOT EXISTS (SELECT 1 FROM `locations` l WHERE l.code = v.code OR l.name = v.name);
