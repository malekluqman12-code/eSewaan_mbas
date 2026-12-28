-- ============================================================================
-- eSewaan MBAS — Migrasi: Surat Kelulusan / Surat Tawaran
--
-- Prasyarat: database/migrasi_applications.sql telah dijalankan.
-- Hanya MENAMBAH 1 jadual baharu (application_letters). Tiada data atau
-- jadual sedia ada diubah/dipadam. Selamat dijalankan berulang kali.
--
-- Peraturan (dikawal dalam includes/surat.php):
--   - Surat hanya dijana oleh Admin MBAS bagi permohonan berstatus 'approved'.
--   - Hanya SATU surat aktif (status 'issued') bagi setiap permohonan.
--   - Surat tidak dipadam: jika tersilap, surat DIBATALKAN (cancelled) dengan sebab,
--     dan surat baharu dijana dengan nombor rujukan baharu. Sejarah kekal.
--   - `snapshot` menyimpan salinan data semasa surat dijana supaya kandungan surat
--     tidak berubah walaupun profil pemohon / lot dikemas kini kemudian.
--
-- Fail PDF disimpan dalam uploads/surat/<id permohonan>/ dengan nama rawak
-- (akses web terus disekat); dihantar melalui surat.php selepas semakan kebenaran.
--
-- Guna: mysql -uroot NAMA_DATABASE < database/migrasi_surat.sql
-- ============================================================================

CREATE TABLE IF NOT EXISTS `application_letters` (
  `id`             int unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int unsigned NOT NULL COMMENT 'applications.id',
  `letter_no`      varchar(40)  NOT NULL COMMENT 'No. rujukan surat (format sementara sehingga disahkan MBAS)',
  `letter_type`    enum('kelulusan','tawaran') NOT NULL,
  `snapshot`       json         NOT NULL COMMENT 'Salinan data surat semasa dijana',
  `template_ver`   varchar(20)  NOT NULL COMMENT 'Versi templat surat',
  `file_path`      varchar(255) NOT NULL COMMENT 'Laluan relatif, cth. uploads/surat/12/xxxx.pdf',
  `file_sha256`    char(64)     NOT NULL COMMENT 'Semakan integriti fail PDF',
  `status`         enum('issued','cancelled') NOT NULL DEFAULT 'issued',
  `issued_by`      int unsigned NOT NULL COMMENT 'users.id (Admin MBAS)',
  `issued_at`      datetime     NOT NULL,
  `cancelled_by`   int unsigned DEFAULT NULL COMMENT 'users.id (Admin MBAS)',
  `cancelled_at`   datetime     DEFAULT NULL,
  `cancel_reason`  varchar(255) DEFAULT NULL,
  `created_at`     datetime     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_letter_no` (`letter_no`),
  KEY `idx_letter_app_status` (`application_id`, `status`),
  KEY `idx_letter_issued_by` (`issued_by`),
  CONSTRAINT `fk_letter_app`       FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`),
  CONSTRAINT `fk_letter_issued_by` FOREIGN KEY (`issued_by`)      REFERENCES `users` (`id`),
  CONSTRAINT `fk_letter_cancel_by` FOREIGN KEY (`cancelled_by`)   REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Surat Kelulusan / Surat Tawaran permohonan sewaan Rumah Kedai';
