-- =====================================================================
--  Sistem eSewaan MBAS (Majlis Bandaraya Alor Setar)
--  Struktur pangkalan data MySQL — versi 1.0
--
--  Enjin   : InnoDB (menyokong Foreign Key & transaksi)
--  Set aksara: utf8mb4 / utf8mb4_unicode_ci (menyokong semua aksara)
--  Diuji   : MySQL 8.0 (Laragon)
--
--  CARA IMPORT (pilih satu):
--   1) HeidiSQL / phpMyAdmin: buka fail ini dan jalankan (Run / Import).
--   2) Terminal Laragon:  mysql -u root < database/esewaan_mbas.sql
--
--  AMARAN: Fail ini MEMADAM database `esewaan_mbas` jika sudah wujud
--  (DROP DATABASE) dan membinanya semula dari kosong.
--
--  Susunan jadual:
--   A. Pengguna & akses   : roles, users, modules, user_permissions,
--                           user_invitations, email_otps
--   B. Premis & sewaan    : owners, locations, premises, rentals
--   C. Kewangan           : rental_bills, payments, payment_allocations,
--                           receipts, arrears_notices
--   D. Sistem             : notifications, audit_logs, settings
--   E. Data asas          : peranan, modul, tetapan, akaun Super Admin
-- =====================================================================

DROP DATABASE IF EXISTS esewaan_mbas;
CREATE DATABASE esewaan_mbas
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE esewaan_mbas;

SET NAMES utf8mb4;
SET time_zone = '+08:00';


-- =====================================================================
--  A. PENGGUNA & AKSES
-- =====================================================================

-- ---------------------------------------------------------------------
-- roles: 3 jenis pengguna (data tetap)
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(20)  NOT NULL COMMENT 'superadmin / admin / pemilik',
    name        VARCHAR(50)  NOT NULL COMMENT 'Nama paparan',
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB COMMENT='Jenis pengguna sistem';

-- ---------------------------------------------------------------------
-- users: semua akaun log masuk (Super Admin, Admin MBAS, Pemilik Premis)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id           TINYINT UNSIGNED NOT NULL,
    name              VARCHAR(150) NOT NULL,
    email             VARCHAR(150) NOT NULL COMMENT 'Log masuk & penghantaran OTP',
    username          VARCHAR(30)  NULL     COMMENT 'ID log masuk staf (cth. superadmin). Kosong bagi pemilik',
    password_hash     VARCHAR(255) NULL     COMMENT 'Kosong bagi Admin yang belum aktifkan jemputan',
    phone             VARCHAR(20)  NULL,
    position          VARCHAR(150) NULL     COMMENT 'Jawatan / jabatan (staf sahaja)',
    status            ENUM('invited','pending_otp','pending_approval','active','inactive','rejected')
                      NOT NULL DEFAULT 'pending_otp',
    email_verified_at DATETIME NULL,
    last_login_at     DATETIME NULL,
    created_by        INT UNSIGNED NULL     COMMENT 'Staf yang mencipta akaun ini (kosong jika daftar sendiri)',
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role_status (role_id, status),
    CONSTRAINT fk_users_role       FOREIGN KEY (role_id)    REFERENCES roles (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_users_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Akaun log masuk semua peranan';

-- ---------------------------------------------------------------------
-- modules: 10 modul yang boleh dibenarkan kepada Admin MBAS
-- ---------------------------------------------------------------------
CREATE TABLE modules (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(30)  NOT NULL COMMENT 'Sama dengan kunci $MODULES dalam includes/auth.php',
    name        VARCHAR(100) NOT NULL,
    menu_group  VARCHAR(30)  NOT NULL COMMENT 'Premis / Kewangan / Lain-lain',
    sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_modules_code (code)
) ENGINE=InnoDB COMMENT='Modul sistem untuk kawalan akses';

-- ---------------------------------------------------------------------
-- user_permissions: modul yang dibenarkan untuk setiap Admin (banyak-ke-banyak)
-- ---------------------------------------------------------------------
CREATE TABLE user_permissions (
    user_id     INT UNSIGNED NOT NULL,
    module_id   TINYINT UNSIGNED NOT NULL,
    granted_by  INT UNSIGNED NULL,
    granted_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, module_id),
    KEY idx_perm_module (module_id),
    CONSTRAINT fk_perm_user       FOREIGN KEY (user_id)    REFERENCES users (id)   ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_perm_module     FOREIGN KEY (module_id)  REFERENCES modules (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_perm_granted_by FOREIGN KEY (granted_by) REFERENCES users (id)   ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Kebenaran modul bagi Admin MBAS';

-- ---------------------------------------------------------------------
-- user_invitations: pautan jemputan Admin (sah 7 hari, sekali guna)
-- ---------------------------------------------------------------------
CREATE TABLE user_invitations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL,
    token_hash  CHAR(64)     NOT NULL COMMENT 'SHA-256 token; token asal hanya dalam pautan e-mel',
    expires_at  DATETIME     NOT NULL,
    used_at     DATETIME     NULL     COMMENT 'Diisi apabila jemputan digunakan',
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_invite_token (token_hash),
    KEY idx_invite_user (user_id),
    CONSTRAINT fk_invite_user       FOREIGN KEY (user_id)    REFERENCES users (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_invite_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Jemputan akaun Admin MBAS';

-- ---------------------------------------------------------------------
-- email_otps: OTP 6 digit untuk pengesahan e-mel
--   - otp_hash   : kod disimpan sebagai hash (password_hash), bukan teks asal
--   - expires_at : masa dijana + 5 minit
--   - attempts   : cubaan salah; ditolak apabila mencapai max_attempts
--   - resend_count / last_sent_at : had hantar semula
--   - used_at    : diisi selepas berjaya -> OTP tidak boleh diguna semula
-- ---------------------------------------------------------------------
CREATE TABLE email_otps (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    purpose       ENUM('register','reset_password') NOT NULL DEFAULT 'register',
    otp_hash      VARCHAR(255) NOT NULL,
    expires_at    DATETIME     NOT NULL,
    attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 5,
    resend_count  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_sent_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at       DATETIME     NULL,
    ip_address    VARCHAR(45)  NULL COMMENT 'IPv4 / IPv6',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_otp_user_purpose (user_id, purpose, used_at),
    CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT chk_otp_attempts CHECK (attempts <= max_attempts)
) ENGINE=InnoDB COMMENT='Kod OTP pengesahan e-mel';


-- =====================================================================
--  B. PEMILIK, PREMIS & SEWAAN
-- =====================================================================

-- ---------------------------------------------------------------------
-- owners: profil pemilik premis.
--   user_id kosong = pemilik yang direkod oleh Admin tetapi belum ada akaun portal.
-- ---------------------------------------------------------------------
CREATE TABLE owners (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id           INT UNSIGNED NULL,
    full_name         VARCHAR(150) NOT NULL,
    ic_no             CHAR(12)     NOT NULL COMMENT 'No. KP 12 digit tanpa sengkang',
    phone             VARCHAR(20)  NULL,
    address           VARCHAR(255) NULL,
    approved_by       INT UNSIGNED NULL     COMMENT 'Admin yang meluluskan akaun portal',
    approved_at       DATETIME     NULL,
    rejection_reason  VARCHAR(255) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_owners_user (user_id),
    UNIQUE KEY uq_owners_ic (ic_no),
    CONSTRAINT fk_owners_user        FOREIGN KEY (user_id)     REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_owners_approved_by FOREIGN KEY (approved_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_owners_ic CHECK (ic_no REGEXP '^[0-9]{12}$')
) ENGINE=InnoDB COMMENT='Profil pemilik / penyewa premis';

-- ---------------------------------------------------------------------
-- locations: kawasan / kompleks premis (Pekan Rabu, Pasar Besar, ...)
-- ---------------------------------------------------------------------
CREATE TABLE locations (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(20)  NOT NULL,
    name        VARCHAR(150) NOT NULL,
    address     VARCHAR(255) NULL,
    zone        VARCHAR(50)  NULL COMMENT 'Zon Bandar / Zon Utara / Zon Selatan',
    status      ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_locations_code (code),
    UNIQUE KEY uq_locations_name (name)
) ENGINE=InnoDB COMMENT='Lokasi / kompleks premis';

-- ---------------------------------------------------------------------
-- premises: premis milik MBAS
-- ---------------------------------------------------------------------
CREATE TABLE premises (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code          VARCHAR(20)  NOT NULL COMMENT 'cth. PR-0012',
    location_id   SMALLINT UNSIGNED NOT NULL,
    lot_no        VARCHAR(30)  NOT NULL COMMENT 'cth. Lot G-12',
    category      ENUM('kedai','gerai','restoran','kiosk') NOT NULL,
    size_desc     VARCHAR(50)  NULL     COMMENT 'cth. 12 x 15 kaki',
    monthly_rent  DECIMAL(10,2) NOT NULL,
    status        ENUM('vacant','rented','maintenance','inactive') NOT NULL DEFAULT 'vacant',
    notes         VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_premises_code (code),
    UNIQUE KEY uq_premises_lot (location_id, lot_no),
    KEY idx_premises_status (status),
    CONSTRAINT fk_premises_location FOREIGN KEY (location_id) REFERENCES locations (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_premises_rent CHECK (monthly_rent >= 0)
) ENGINE=InnoDB COMMENT='Premis sewaan MBAS';

-- ---------------------------------------------------------------------
-- rentals: perjanjian sewaan (premis <-> pemilik)
--   monthly_rent disalin semasa perjanjian dibuat supaya bil lama tidak
--   berubah jika kadar premis dikemaskini.
--   Peraturan "satu sewaan aktif bagi satu premis" disemak dalam PHP.
-- ---------------------------------------------------------------------
CREATE TABLE rentals (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    agreement_no   VARCHAR(30)  NOT NULL COMMENT 'cth. SW-2024-0311',
    account_no     VARCHAR(20)  NOT NULL COMMENT 'No. Akaun Sewaan, cth. AK-100312',
    premise_id     INT UNSIGNED NOT NULL,
    owner_id       INT UNSIGNED NOT NULL,
    business_name  VARCHAR(150) NOT NULL,
    start_date     DATE NOT NULL,
    end_date       DATE NOT NULL,
    monthly_rent   DECIMAL(10,2) NOT NULL,
    deposit        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status         ENUM('pending','active','expired','terminated') NOT NULL DEFAULT 'pending',
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rentals_agreement (agreement_no),
    UNIQUE KEY uq_rentals_account (account_no),
    KEY idx_rentals_premise_status (premise_id, status),
    KEY idx_rentals_owner (owner_id),
    KEY idx_rentals_end_date (end_date),
    CONSTRAINT fk_rentals_premise    FOREIGN KEY (premise_id) REFERENCES premises (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rentals_owner      FOREIGN KEY (owner_id)   REFERENCES owners (id)   ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rentals_created_by FOREIGN KEY (created_by) REFERENCES users (id)    ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_rentals_dates   CHECK (end_date >= start_date),
    CONSTRAINT chk_rentals_amounts CHECK (monthly_rent >= 0 AND deposit >= 0)
) ENGINE=InnoDB COMMENT='Perjanjian sewaan premis';


-- =====================================================================
--  C. KEWANGAN
-- =====================================================================

-- ---------------------------------------------------------------------
-- rental_bills: bil sewa bulanan (satu bil sebulan bagi setiap sewaan)
--   Tunggakan TIDAK disimpan berasingan: tunggakan = bil berstatus
--   unpaid/partial yang telah melepasi due_date.
-- ---------------------------------------------------------------------
CREATE TABLE rental_bills (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bill_no       VARCHAR(30)  NOT NULL COMMENT 'cth. BL-2612-0312',
    rental_id     INT UNSIGNED NOT NULL,
    bill_month    DATE NOT NULL COMMENT 'Hari pertama bulan bil, cth. 2026-12-01',
    amount        DECIMAL(10,2) NOT NULL,
    late_charge   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    due_date      DATE NOT NULL,
    status        ENUM('unpaid','partial','paid','cancelled') NOT NULL DEFAULT 'unpaid',
    generated_by  INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bills_no (bill_no),
    UNIQUE KEY uq_bills_rental_month (rental_id, bill_month),
    KEY idx_bills_status_due (status, due_date),
    CONSTRAINT fk_bills_rental       FOREIGN KEY (rental_id)    REFERENCES rentals (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_bills_generated_by FOREIGN KEY (generated_by) REFERENCES users (id)   ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_bills_amounts CHECK (amount >= 0 AND late_charge >= 0),
    CONSTRAINT chk_bills_month   CHECK (DAY(bill_month) = 1)
) ENGINE=InnoDB COMMENT='Bil sewa bulanan';

-- ---------------------------------------------------------------------
-- payments: setiap bayaran / percubaan bayaran
--   method : online (gateway), bank_transfer (bukti), counter, cheque
--   gateway_* : DISEDIAKAN untuk integrasi payment gateway kemudian;
--               dibiarkan kosong selagi gateway belum disambung.
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_ref       VARCHAR(30)  NOT NULL COMMENT 'cth. BK-0101',
    rental_id         INT UNSIGNED NOT NULL,
    paid_by_user_id   INT UNSIGNED NULL COMMENT 'Pemilik yang membayar (kosong jika bayar di kaunter)',
    recorded_by       INT UNSIGNED NULL COMMENT 'Staf yang merekod bayaran manual',
    method            ENUM('online','bank_transfer','counter','cheque') NOT NULL,
    channel           VARCHAR(50)  NULL COMMENT 'cth. FPX, DuitNow QR, Maybank2u',
    amount            DECIMAL(10,2) NOT NULL,
    bank_ref          VARCHAR(50)  NULL COMMENT 'No. rujukan transaksi bank',
    proof_file        VARCHAR(255) NULL COMMENT 'Laluan fail dalam uploads/bukti/',
    status            ENUM('pending','under_review','successful','failed','rejected') NOT NULL DEFAULT 'pending',
    verified_by       INT UNSIGNED NULL,
    verified_at       DATETIME NULL,
    rejection_reason  VARCHAR(255) NULL,
    gateway_name      VARCHAR(50)  NULL,
    gateway_txn_id    VARCHAR(100) NULL,
    gateway_status    VARCHAR(50)  NULL,
    gateway_payload   JSON NULL     COMMENT 'Jawapan penuh daripada gateway (untuk semakan)',
    paid_at           DATETIME NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_ref (payment_ref),
    UNIQUE KEY uq_payments_gateway_txn (gateway_txn_id),
    KEY idx_payments_rental (rental_id),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_rental      FOREIGN KEY (rental_id)       REFERENCES rentals (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payments_paid_by     FOREIGN KEY (paid_by_user_id) REFERENCES users (id)   ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_payments_recorded_by FOREIGN KEY (recorded_by)     REFERENCES users (id)   ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_payments_verified_by FOREIGN KEY (verified_by)     REFERENCES users (id)   ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB COMMENT='Bayaran sewa';

-- ---------------------------------------------------------------------
-- payment_allocations: bil yang dilangsaikan oleh satu bayaran
--   (satu bayaran boleh melangsaikan beberapa bil)
-- ---------------------------------------------------------------------
CREATE TABLE payment_allocations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    payment_id  INT UNSIGNED NOT NULL,
    bill_id     INT UNSIGNED NOT NULL,
    amount      DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_alloc_payment_bill (payment_id, bill_id),
    KEY idx_alloc_bill (bill_id),
    CONSTRAINT fk_alloc_payment FOREIGN KEY (payment_id) REFERENCES payments (id)     ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_alloc_bill    FOREIGN KEY (bill_id)    REFERENCES rental_bills (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_alloc_amount CHECK (amount > 0)
) ENGINE=InnoDB COMMENT='Pembahagian bayaran kepada bil';

-- ---------------------------------------------------------------------
-- receipts: resit rasmi (satu bayaran = satu resit; hanya selepas disahkan)
-- ---------------------------------------------------------------------
CREATE TABLE receipts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_no    VARCHAR(30)  NOT NULL COMMENT 'cth. RS-2026-01284',
    payment_id    INT UNSIGNED NOT NULL,
    amount        DECIMAL(10,2) NOT NULL,
    issued_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    issued_by     INT UNSIGNED NULL COMMENT 'Kosong jika dijana automatik (bayaran dalam talian)',
    file_path     VARCHAR(255) NULL,
    cancelled_at  DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_receipts_no (receipt_no),
    UNIQUE KEY uq_receipts_payment (payment_id),
    CONSTRAINT fk_receipts_payment   FOREIGN KEY (payment_id) REFERENCES payments (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_receipts_issued_by FOREIGN KEY (issued_by)  REFERENCES users (id)    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Resit rasmi pembayaran';

-- ---------------------------------------------------------------------
-- arrears_notices: notis tunggakan yang dihantar (Notis 1, Notis 2, Notis Akhir)
-- ---------------------------------------------------------------------
CREATE TABLE arrears_notices (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    rental_id     INT UNSIGNED NOT NULL,
    notice_level  ENUM('1','2','final') NOT NULL,
    amount_due    DECIMAL(10,2) NOT NULL,
    channel       ENUM('sms','email','letter') NOT NULL,
    sent_by       INT UNSIGNED NULL,
    sent_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notices_rental (rental_id, sent_at),
    CONSTRAINT fk_notices_rental  FOREIGN KEY (rental_id) REFERENCES rentals (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_notices_sent_by FOREIGN KEY (sent_by)   REFERENCES users (id)   ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Notis peringatan tunggakan';


-- =====================================================================
--  D. SISTEM
-- =====================================================================

-- ---------------------------------------------------------------------
-- notifications: makluman kepada pengguna (satu baris bagi setiap penerima)
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NOT NULL COMMENT 'Penerima',
    type        VARCHAR(30)  NOT NULL COMMENT 'cth. bill_new, payment_verified, payment_rejected, account_approved',
    title       VARCHAR(150) NOT NULL,
    message     TEXT NOT NULL,
    link        VARCHAR(255) NULL,
    read_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notif_user_read (user_id, read_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Notifikasi pengguna';

-- ---------------------------------------------------------------------
-- audit_logs: jejak audit (siapa buat apa, bila, data sebelum/selepas)
-- ---------------------------------------------------------------------
CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     INT UNSIGNED NULL COMMENT 'Kosong untuk tindakan sistem',
    action      VARCHAR(50)  NOT NULL COMMENT 'cth. login, payment.verify, admin.invite',
    table_name  VARCHAR(50)  NULL,
    record_id   INT UNSIGNED NULL,
    old_values  JSON NULL,
    new_values  JSON NULL,
    ip_address  VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_user (user_id, created_at),
    KEY idx_audit_record (table_name, record_id),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Log audit sistem';

-- ---------------------------------------------------------------------
-- settings: tetapan sistem (kunci -> nilai)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
    setting_key    VARCHAR(50) NOT NULL,
    setting_value  TEXT NULL,
    updated_by     INT UNSIGNED NULL,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key),
    CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Tetapan sistem';


-- =====================================================================
--  E. DATA ASAS (diperlukan supaya sistem boleh digunakan)
-- =====================================================================

INSERT INTO roles (id, code, name) VALUES
    (1, 'superadmin', 'Super Admin'),
    (2, 'admin',      'Admin MBAS'),
    (3, 'pemilik',    'Pemilik Premis');

-- Sama dengan $MODULES dalam includes/auth.php
INSERT INTO modules (code, name, menu_group, sort_order) VALUES
    ('premis',     'Pengurusan Premis',   'Premis',    1),
    ('lokasi',     'Lokasi Premis',       'Premis',    2),
    ('pemilik',    'Pengurusan Pemilik',  'Premis',    3),
    ('sewaan',     'Pengurusan Sewaan',   'Premis',    4),
    ('pembayaran', 'Pembayaran Bulanan',  'Kewangan',  5),
    ('pengesahan', 'Pengesahan Bayaran',  'Kewangan',  6),
    ('sejarah',    'Sejarah Pembayaran',  'Kewangan',  7),
    ('tunggakan',  'Tunggakan',           'Kewangan',  8),
    ('notifikasi', 'Notifikasi',          'Lain-lain', 9),
    ('laporan',    'Laporan',             'Lain-lain', 10);

-- Akaun Super Admin awal. Kata laluan: super123
-- PENTING: tukar kata laluan ini sebelum sistem digunakan secara sebenar.
INSERT INTO users (id, role_id, name, email, username, password_hash, position, status, email_verified_at) VALUES
    (1, 1, 'Pentadbir Sistem', 'superadmin@contoh.mbas', 'superadmin',
     '$2y$10$M75I1078kUNYwJKRIPCk1e8XWOK7ZWEC3WTpA7D/UigtqyHZi4DGy',
     'Unit Teknologi Maklumat', 'active', NOW());

INSERT INTO settings (setting_key, setting_value, updated_by) VALUES
    ('org_name',              'Majlis Bandaraya Alor Setar', 1),
    ('org_short',             'MBAS', 1),
    ('org_address',           '[Alamat rasmi MBAS], Alor Setar, Kedah Darul Aman', 1),
    ('org_phone',             '', 1),
    ('org_email',             '', 1),
    ('org_website',           '', 1),
    ('bill_due_day',          '0',   1),   -- 0 = hari terakhir bulan
    ('late_charge_percent',   '5.00', 1),  -- caj lewat (% daripada amaun bil)
    ('otp_valid_minutes',     '5',   1),
    ('otp_max_attempts',      '5',   1),
    ('otp_resend_seconds',    '60',  1),
    ('otp_max_resend',        '3',   1),
    ('invite_valid_days',     '7',   1);
