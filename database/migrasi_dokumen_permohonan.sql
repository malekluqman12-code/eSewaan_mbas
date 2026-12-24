-- ============================================================================
-- eSewaan MBAS — Migrasi: tujuan sewaan & dokumen sokongan permohonan
--
-- Prasyarat: database/migrasi_applications.sql telah dijalankan.
-- Hanya MENAMBAH: 1 medan baharu (applications.purpose) dan 1 jadual baharu
-- (application_documents). Tiada data atau jadual sedia ada diubah/dipadam.
-- Selamat dijalankan berulang kali.
--
-- Jenis dokumen (doc_type):
--   ic    = Salinan Kad Pengenalan
--   ssm   = Dokumen Pendaftaran Perniagaan (SSM)
--   bank  = Penyata Bank 3 Bulan Terkini
--
-- Fail disimpan dalam uploads/permohonan/<id permohonan>/ dengan nama rawak
-- (akses web terus disekat); dipaparkan melalui dokumen-permohonan.php.
--
-- Guna: mysql -uroot NAMA_DATABASE < database/migrasi_dokumen_permohonan.sql
-- ============================================================================

-- 1) applications.purpose (Tujuan Sewaan) — tambah jika belum wujud
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = 'purpose');
SET @sql := IF(@ada = 0,
  "ALTER TABLE `applications` ADD COLUMN `purpose` varchar(1000) DEFAULT NULL COMMENT 'Tujuan sewaan / cadangan perniagaan' AFTER `business_type`",
  'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2) Dokumen sokongan permohonan
CREATE TABLE IF NOT EXISTS `application_documents` (
  `id`             int unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int unsigned NOT NULL COMMENT 'applications.id',
  `doc_type`       enum('ic','ssm','bank') NOT NULL,
  `file_path`      varchar(255) NOT NULL COMMENT 'Laluan relatif, cth. uploads/permohonan/12/xxxx.pdf',
  `original_name`  varchar(255) NOT NULL COMMENT 'Nama fail asal (paparan sahaja)',
  `mime_type`      varchar(100) NOT NULL,
  `file_size`      int unsigned NOT NULL COMMENT 'Bait',
  `uploaded_by`    int unsigned DEFAULT NULL COMMENT 'users.id',
  `uploaded_at`    datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appdoc_type` (`application_id`, `doc_type`),
  KEY `fk_appdoc_user` (`uploaded_by`),
  CONSTRAINT `fk_appdoc_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_appdoc_user`        FOREIGN KEY (`uploaded_by`)    REFERENCES `users` (`id`)        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Dokumen sokongan permohonan sewaan Rumah Kedai';
