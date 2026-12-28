-- ============================================================================
-- eSewaan MBAS — Migrasi: Arkib Permohonan
--
-- Prasyarat: database/migrasi_applications.sql telah dijalankan.
-- Hanya MENAMBAH 3 medan + 1 indeks pada jadual `applications`.
-- Tiada jadual baharu. Tiada data atau medan sedia ada diubah/dipadam.
-- Selamat dijalankan berulang kali.
--
--   is_archived  1 = permohonan diarkibkan (disembunyikan daripada Semakan Permohonan)
--   archived_at  tarikh & masa diarkibkan
--   archived_by  Admin MBAS yang mengarkibkan (users.id)
--
-- Hanya permohonan berstatus Ditolak (rejected) / Tidak Lulus (not_approved)
-- boleh diarkibkan (dikawal oleh kod). Status permohonan TIDAK diubah.
--
-- Guna: mysql -uroot NAMA_DATABASE < database/migrasi_arkib.sql
-- ============================================================================

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = 'is_archived');
SET @sql := IF(@ada = 0,
  "ALTER TABLE `applications`
     ADD COLUMN `is_archived` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = diarkibkan' AFTER `decided_at`,
     ADD COLUMN `archived_at` datetime DEFAULT NULL COMMENT 'Tarikh diarkibkan' AFTER `is_archived`,
     ADD COLUMN `archived_by` int unsigned DEFAULT NULL COMMENT 'Admin yang mengarkibkan (users.id)' AFTER `archived_at`,
     ADD KEY `idx_applications_arkib` (`is_archived`, `status`),
     ADD CONSTRAINT `fk_applications_archived_by` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE",
  'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
