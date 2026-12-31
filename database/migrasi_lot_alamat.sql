-- ============================================================================
-- eSewaan MBAS — Migrasi: Alamat / Keterangan Lokasi Terperinci bagi lot (Pengurusan Lot Rumah Kedai)
--
-- Tambah 1 medan pada jadual `premises` (ALTER ADD COLUMN sahaja; data sedia ada tidak diubah):
--   location_detail  alamat / keterangan lokasi terperinci lot (cth. Blok A, Tingkat Bawah, bersebelahan ...)
--                    NULL = belum diperoleh daripada MBAS
--
-- Selamat dijalankan berulang kali (medan yang sudah wujud dilangkau).
-- Guna: mysql -uroot NAMA_DATABASE < database/migrasi_lot_alamat.sql
-- ============================================================================

SET @db := DATABASE();

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'premises' AND COLUMN_NAME = 'location_detail') = 0,
    "ALTER TABLE `premises` ADD COLUMN `location_detail` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Alamat / keterangan lokasi terperinci lot (NULL = belum diperoleh)' AFTER `lot_no`",
    'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
