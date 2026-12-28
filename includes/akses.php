<?php
/**
 * eSewaan MBAS — Kawalan akses pusat mengikut peranan (skop Rumah Kedai MBAS).
 *
 * Dimuat oleh includes/config.php, iaitu fail pertama yang dimuat oleh SETIAP halaman.
 * Semakan dibuat di pelayan SEBELUM kod halaman berjalan (termasuk POST), jadi
 * menyembunyikan menu bukan satu-satunya perlindungan.
 *
 * Senarai putih (whitelist): Admin MBAS dan Pemohon hanya boleh membuka halaman yang
 * disenaraikan di bawah. Halaman lain — termasuk modul lama (premis, lokasi, pemilik,
 * sewaan, pembayaran, kutipan, tunggakan, resit, pembaharuan perjanjian) dan sebarang
 * halaman baharu yang belum disenaraikan — disekat dan pengguna dibawa ke Dashboard.
 *
 * Setiap halaman yang dibenarkan masih mempunyai semakan require_access() sendiri
 * (peranan + modul), dan semakan pemilikan data (cth. dokumen-permohonan.php).
 * Peranan lain (cth. Super Admin, tidak lagi digunakan) tiada halaman dibenarkan langsung —
 * sesi ditamatkan oleh current_user() dan, sebagai pertahanan kedua, disekat di sini.
 */

/** Halaman awam (tanpa log masuk / proses akaun). */
const AKSES_AWAM = ['index.php', 'login.php', 'logout.php', 'daftar.php', 'sahkan-otp.php', 'lupa-kata-laluan.php', 'jemputan.php'];

/** Halaman yang dibenarkan bagi setiap peranan. */
const AKSES_PERANAN = [
    'admin' => [
        'dashboard.php',            // Dashboard Admin MBAS
        'permohonan.php',           // Semakan Permohonan
        'arkib-permohonan.php',     // Arkib Permohonan (Ditolak / Tidak Lulus; modul `sewaan`)
        'dokumen-permohonan.php',   // dokumen pemohon (semakan modul `sewaan` dalam halaman)
        'surat.php',                // Surat Kelulusan / Tawaran: pratonton & semua surat (modul `sewaan`)
        'notifikasi.php',           // peti notifikasi (loceng topbar)
        'tukar-kata-laluan.php',
    ],
    'pemilik' => [                  // dipaparkan sebagai "Pemohon"
        'portal.php',               // Dashboard Pemohon
        'cari-lot.php',
        'permohonan-baharu.php',
        'permohonan-saya.php',
        'profil.php',
        'dokumen-permohonan.php',   // dokumen permohonan milik sendiri sahaja (semakan dalam halaman)
        'surat.php',                // surat AKTIF bagi permohonan sendiri sahaja (semakan dalam halaman)
        'notifikasi-saya.php',      // keputusan permohonan (loceng topbar)
        'tukar-kata-laluan.php',
    ],
];

/** Modul lama yang tidak lagi digunakan (untuk mesej yang lebih jelas). */
const AKSES_MODUL_LAMA = [
    'premis.php', 'lokasi.php', 'pemilik.php', 'sewaan.php', 'pembayaran.php', 'pengesahan.php', 'sejarah.php',
    'tunggakan.php', 'resit.php', 'bukti.php', 'laporan.php', 'carian.php',
    'bayar.php', 'bil.php', 'premis-saya.php', 'sejarah-saya.php', 'tunggakan-saya.php',
];

/**
 * Benar jika halaman (cth. 'sewaan.php?id=3') boleh dibuka oleh pengguna semasa mengikut senarai putih.
 * Digunakan untuk tidak memaparkan pautan ke halaman yang disekat (cth. pautan notifikasi lama).
 */
function akses_halaman_dibenarkan($link)
{
    $page = strtolower(preg_replace('/[?#].*$/', '', basename((string)$link)));
    $u = current_user();
    if (!$u) return true;                                              // tiada sesi: require_access() akan ke login
    if (!isset(AKSES_PERANAN[$u['role']])) return false;              // peranan tidak sah (cth. Super Admin)
    return in_array($page, AKSES_PERANAN[$u['role']], true);
}

/** Sekat halaman yang tidak dibenarkan bagi pengguna semasa. */
function akses_semak_halaman()
{
    if (PHP_SAPI === 'cli') return;                                   // skrip terminal (migrasi / ujian)
    $page = strtolower(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($page === '' || in_array($page, AKSES_AWAM, true)) return;   // halaman awam mengurus sesi sendiri
    $u = current_user();
    if (!$u) return;                                                  // tiada sesi → require_access() ke login
    if (!isset(AKSES_PERANAN[$u['role']])) {                          // peranan tidak sah: tamatkan sesi
        audit_log('access.blocked_role', null, null, null, ['role' => $u['role'], 'page' => $page]);
        unset($_SESSION['uid']);
        $_SESSION['flash'] = 'Peranan akaun ini tidak lagi digunakan dalam sistem eSewaan MBAS.';
        header('Location: login.php'); exit;
    }
    if (in_array($page, AKSES_PERANAN[$u['role']], true)) return;

    audit_log('access.denied', null, null, null, ['page' => $page, 'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET']);
    deny_to_home(in_array($page, AKSES_MODUL_LAMA, true)
        ? 'Modul tersebut tidak lagi digunakan dalam sistem eSewaan MBAS.'
        : 'Anda tidak mempunyai kebenaran untuk mencapai halaman tersebut.');
}
