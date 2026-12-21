-- =====================================================================
--  Sistem eSewaan MBAS — DATA CONTOH (PILIHAN, untuk ujian sahaja)
--
--  Import SELEPAS esewaan_mbas.sql. Data ini sepadan dengan paparan demo
--  sedia ada (includes/owner_data.php, dashboard). JANGAN import ke
--  pangkalan data sebenar (production).
--
--  Akaun ujian:
--    Admin MBAS     : admin               / admin123   (4 modul kewangan)
--    Pemilik Premis : ahmad@contoh.mbas   / pemilik123 (No. KP 780512-02-5531)
-- =====================================================================

USE esewaan_mbas;
SET NAMES utf8mb4;

START TRANSACTION;

-- ---------- Pengguna ----------
INSERT INTO users (id, role_id, name, email, username, password_hash, phone, position, status, email_verified_at, created_by) VALUES
    (2, 2, 'Siti Hajar binti Kamal', 'sitihajar@contoh.mbas', 'admin',
     '$2y$10$f2Pz1fH6hvETU478WHUOZe5fnlVRm4R2YYegxPTBrTgSsW.NJO.O2', NULL, 'Jabatan Perbendaharaan', 'active', NOW(), 1),
    (3, 3, 'Mohd Ahmad bin Ismail', 'ahmad@contoh.mbas', NULL,
     '$2y$10$dapys2ZJM01NFDspPRXv4uEPjIujoLkzLVTAPVhfeniT3ny8JpimW', '012-345 6789', NULL, 'active', NOW(), NULL);

-- Admin MBAS: modul kewangan sahaja
INSERT INTO user_permissions (user_id, module_id, granted_by)
SELECT 2, id, 1 FROM modules WHERE code IN ('pembayaran','pengesahan','sejarah','tunggakan');

-- ---------- Pemilik ----------
INSERT INTO owners (id, user_id, full_name, ic_no, phone, address, approved_by, approved_at) VALUES
    (1, 3,    'Mohd Ahmad bin Ismail',      '780512025531', '012-345 6789', 'Alor Setar, Kedah', 1, NOW()),
    (2, NULL, 'Salmah binti Yusof',         '800214025212', '013-456 7890', 'Alor Setar, Kedah', NULL, NULL),
    (3, NULL, 'Nur Aisyah binti Hamid',     '880921026044', '017-234 5678', 'Alor Setar, Kedah', NULL, NULL),
    (4, NULL, 'Ali bin Osman',              '750630025117', '019-876 5432', 'Alor Setar, Kedah', NULL, NULL);

-- ---------- Lokasi & premis ----------
INSERT INTO locations (id, code, name, address, zone) VALUES
    (1, 'LK-01', 'Pekan Rabu',              'Jalan Tunku Ibrahim, 05000 Alor Setar', 'Zon Bandar'),
    (2, 'LK-02', 'Medan Selera Stadium',    'Jalan Stadium, 05100 Alor Setar',       'Zon Bandar'),
    (3, 'LK-03', 'Pasar Besar Alor Setar',  'Jalan Pasar, 05000 Alor Setar',         'Zon Bandar');

-- Status premis mesti sepadan dengan sewaan: Disewa hanya jika ada sewaan Aktif yang meliputi hari ini.
-- PR-0211: sewaan SW-2023-0918 telah Tamat (30/09/2026) → Kosong. Selepas tarikh tamat sewaan lain berlalu,
-- penyelarasan berkala (tetapan premis_sync_auto) mengemas kini status secara automatik.
INSERT INTO premises (id, code, location_id, lot_no, category, size_desc, monthly_rent, status) VALUES
    (1, 'PR-0012', 1, 'Lot G-12', 'kedai',    '12 x 15 kaki', 450.00, 'rented'),
    (2, 'PR-0013', 1, 'Lot G-13', 'kedai',    '12 x 15 kaki', 450.00, 'vacant'),
    (3, 'PR-0031', 1, 'Lot F-05', 'kedai',    '12 x 15 kaki', 520.00, 'rented'),
    (4, 'PR-0105', 2, 'Lot 3',    'restoran', '20 x 30 kaki', 680.00, 'rented'),
    (5, 'PR-0211', 3, 'Gerai 18', 'gerai',    '6 x 8 kaki',   180.00, 'vacant');

-- ---------- Sewaan ----------
INSERT INTO rentals (id, agreement_no, account_no, premise_id, owner_id, business_name, start_date, end_date, monthly_rent, deposit, status, created_by) VALUES
    (1, 'SW-2024-0311', 'AK-100312', 1, 1, 'Kedai Runcit Pak Mat',        '2024-01-01', '2026-12-31', 450.00, 1350.00, 'active', 1),
    (2, 'SW-2025-0120', 'AK-100325', 3, 3, 'Butik Aisyah Collection',     '2025-02-01', '2028-01-31', 520.00, 1560.00, 'active', 1),
    (3, 'SW-2024-0402', 'AK-100288', 4, 2, 'Restoran Nasi Kandar Salmah', '2024-06-01', '2027-05-31', 680.00, 2040.00, 'active', 1),
    (4, 'SW-2023-0918', 'AK-100331', 5, 4, 'Kedai Gunting Rambut Ali',    '2023-10-01', '2026-09-30', 180.00,  540.00, 'expired', 1);

-- ---------- Bil (pemilik AK-100312, sama seperti portal demo) ----------
INSERT INTO rental_bills (id, bill_no, rental_id, bill_month, amount, late_charge, due_date, status, generated_by) VALUES
    (1, 'BL-2608-0312', 1, '2026-08-01', 450.00,  0.00, '2026-08-31', 'paid',   1),
    (2, 'BL-2609-0312', 1, '2026-09-01', 450.00, 22.50, '2026-09-30', 'unpaid', 1),
    (3, 'BL-2610-0312', 1, '2026-10-01', 450.00,  0.00, '2026-10-31', 'paid',   1),
    (4, 'BL-2611-0312', 1, '2026-11-01', 450.00,  0.00, '2026-11-30', 'paid',   1),
    (5, 'BL-2612-0312', 1, '2026-12-01', 450.00,  0.00, '2026-12-31', 'paid',   1),
    (6, 'BL-2701-0312', 1, '2027-01-01', 450.00,  0.00, '2027-01-31', 'unpaid', 1);

-- ---------- Bayaran ----------
INSERT INTO payments (id, payment_ref, rental_id, paid_by_user_id, recorded_by, method, channel, amount, bank_ref, proof_file, status, verified_by, verified_at, rejection_reason, paid_at) VALUES
    (1, 'PY-2026-0631', 1, 3,    NULL, 'online',        'FPX',          450.00, NULL,           NULL, 'successful',   NULL, NULL,               NULL, '2026-08-06 10:12:00'),
    (2, 'BK-0071',      1, 3,    NULL, 'bank_transfer', 'Maybank2u',    450.00, 'MBB 7710 2290', 'uploads/bukti/contoh-bk0071.jpg', 'rejected', 2, '2026-10-04 09:30:00', 'Gambar bukti tidak jelas.', '2026-10-03 20:15:00'),
    (3, 'PY-2026-0915', 1, 3,    NULL, 'online',        'DuitNow QR',   450.00, NULL,           NULL, 'successful',   NULL, NULL,               NULL, '2026-10-12 11:40:00'),
    (4, 'PY-2026-1102', 1, NULL, 2,    'counter',       'Kaunter MBAS', 450.00, NULL,           NULL, 'successful',   2,    '2026-11-08 10:05:00', NULL, '2026-11-08 10:05:00'),
    (5, 'PY-2026-1284', 1, 3,    NULL, 'online',        'FPX',          450.00, NULL,           NULL, 'successful',   NULL, NULL,               NULL, '2026-12-10 09:14:00'),
    (6, 'BK-0101',      1, 3,    NULL, 'bank_transfer', 'Maybank2u',    472.50, 'MBB 8812 4471', 'uploads/bukti/contoh-bk0101.jpg', 'under_review', NULL, NULL, NULL, '2026-12-10 08:30:00');

INSERT INTO payment_allocations (payment_id, bill_id, amount) VALUES
    (1, 1, 450.00),
    (2, 2, 450.00),
    (3, 3, 450.00),
    (4, 4, 450.00),
    (5, 5, 450.00),
    (6, 2, 472.50);

-- ---------- Resit (hanya bayaran yang berjaya) ----------
INSERT INTO receipts (receipt_no, payment_id, amount, issued_at, issued_by) VALUES
    ('RS-2026-00631', 1, 450.00, '2026-08-06 10:12:00', NULL),
    ('RS-2026-00915', 3, 450.00, '2026-10-12 11:40:00', NULL),
    ('RS-2026-01102', 4, 450.00, '2026-11-08 10:05:00', 2),
    ('RS-2026-01284', 5, 450.00, '2026-12-10 09:14:00', NULL);

-- ---------- Notis tunggakan, notifikasi, audit ----------
INSERT INTO arrears_notices (rental_id, notice_level, amount_due, channel, sent_by, sent_at) VALUES
    (1, '1', 472.50, 'email', 2, '2026-10-15 09:00:00');

INSERT INTO notifications (user_id, type, title, message, link, read_at, created_at) VALUES
    (3, 'bill_new',         'Bil baharu dikeluarkan',     'Bil Januari 2027 berjumlah RM 450.00 telah dikeluarkan. Tarikh akhir 31/01/2027.', 'bil.php', NULL, '2026-12-15 08:00:00'),
    (3, 'payment_review',   'Bukti pembayaran diterima',  'Bukti BK-0101 bagi bil September 2026 sedang disemak oleh pihak MBAS.', 'sejarah-saya.php', NULL, '2026-12-10 08:31:00'),
    (3, 'payment_verified', 'Resit pembayaran',           'Pembayaran RM 450.00 bagi bil Disember 2026 berjaya. Resit RS-2026-01284 tersedia.', 'sejarah-saya.php', '2026-12-10 12:00:00', '2026-12-10 09:15:00'),
    (2, 'payment_review',   'Bukti bayaran untuk disemak','Bukti BK-0101 daripada AK-100312 menunggu pengesahan.', 'pengesahan.php', NULL, '2026-12-10 08:31:00');

INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values, ip_address, created_at) VALUES
    (1, 'admin.invite',   'users',    2, JSON_OBJECT('email', 'sitihajar@contoh.mbas'), '127.0.0.1', '2026-12-01 09:00:00'),
    (2, 'payment.reject', 'payments', 2, JSON_OBJECT('status', 'rejected'),             '127.0.0.1', '2026-10-04 09:30:00'),
    (2, 'payment.record', 'payments', 4, JSON_OBJECT('method', 'counter', 'amount', 450), '127.0.0.1', '2026-11-08 10:05:00');

COMMIT;
