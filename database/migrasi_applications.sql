-- ============================================================================
-- eSewaan MBAS — Migrasi: jadual permohonan sewaan Rumah Kedai (applications)
--
-- Hanya MENAMBAH satu jadual baharu. Tiada jadual sedia ada diubah atau dipadam.
-- Selamat dijalankan berulang kali (CREATE TABLE IF NOT EXISTS).
--
-- Status permohonan (aliran kerja):
--   submitted     = Menunggu Semakan        (baru dihantar oleh pemohon)
--   accepted      = Diterima untuk Proses   (lengkap, diterima untuk diproses)
--   rejected      = Ditolak                 (tidak lengkap / tidak layak semasa saringan)
--   interview     = Menunggu Temu Duga      (dipanggil temu duga)
--   approved      = Lulus                   (keputusan akhir)
--   not_approved  = Tidak Lulus             (keputusan akhir)
--
-- Guna: mysql -uroot NAMA_DATABASE < database/migrasi_applications.sql
-- ============================================================================

CREATE TABLE IF NOT EXISTS `applications` (
  `id`             int unsigned NOT NULL AUTO_INCREMENT,
  `ref_no`         varchar(20)  NOT NULL COMMENT 'No. rujukan permohonan, cth. PM-2026-00001',
  `user_id`        int unsigned NOT NULL COMMENT 'Pemohon (users.id)',
  `premise_id`     int unsigned DEFAULT NULL COMMENT 'Lot Rumah Kedai yang dipohon (premises.id)',
  `business_name`  varchar(150) DEFAULT NULL,
  `business_type`  varchar(100) DEFAULT NULL,
  `status`         enum('submitted','accepted','rejected','interview','approved','not_approved')
                   NOT NULL DEFAULT 'submitted',
  `status_note`    varchar(255) DEFAULT NULL COMMENT 'Catatan / sebab keputusan untuk pemohon',
  `interview_at`   datetime     DEFAULT NULL,
  `decided_by`     int unsigned DEFAULT NULL,
  `decided_at`     datetime     DEFAULT NULL,
  `created_at`     datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Tarikh permohonan',
  `updated_at`     datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_applications_ref` (`ref_no`),
  KEY `idx_applications_user` (`user_id`, `created_at`),
  KEY `idx_applications_status` (`status`),
  KEY `fk_applications_premise` (`premise_id`),
  KEY `fk_applications_decided_by` (`decided_by`),
  CONSTRAINT `fk_applications_user`       FOREIGN KEY (`user_id`)    REFERENCES `users` (`id`)    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_premise`    FOREIGN KEY (`premise_id`) REFERENCES `premises` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_applications_decided_by` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`)    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Permohonan sewaan Rumah Kedai MBAS';
