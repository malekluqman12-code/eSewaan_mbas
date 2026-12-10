<?php
/**
 * eSewaan MBAS — Pengesahan, peranan & kebenaran modul
 *
 * Peranan:
 *   superadmin — capaian penuh; menjemput admin & menetapkan kebenaran
 *   admin      — hanya modul yang dibenarkan oleh Super Admin
 *   pemilik    — portal pemilik premis (data sendiri sahaja)
 *
 * Akaun disimpan dalam data/users.json (sementara, sebelum MySQL).
 * Kata laluan disimpan sebagai hash (password_hash).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

define('USERS_FILE', BASE_PATH . '/data/users.json');
define('INVITE_DAYS', 7);

$ROLES = [
    'superadmin' => 'Super Admin',
    'admin'      => 'Admin MBAS',
    'pemilik'    => 'Pemilik Premis',
];
const STAFF = ['superadmin', 'admin'];

/**
 * Modul yang boleh diberi kebenaran kepada Admin.
 * key => [label, ikon, fail, kumpulan menu, penerangan]
 * Kunci yang sama digunakan sebagai $PAGE pada setiap halaman.
 */
$MODULES = [
    'premis'     => ['Pengurusan Premis', 'bi-shop', 'premis.php', 'Premis', 'Senarai & rekod premis'],
    'lokasi'     => ['Lokasi Premis', 'bi-geo-alt', 'lokasi.php', 'Premis', 'Kawasan & kompleks premis'],
    'pemilik'    => ['Pengurusan Pemilik', 'bi-people', 'pemilik.php', 'Premis', 'Maklumat penyewa'],
    'sewaan'     => ['Pengurusan Sewaan', 'bi-file-earmark-text', 'sewaan.php', 'Premis', 'Perjanjian & pembaharuan'],
    'pembayaran' => ['Pembayaran Bulanan', 'bi-credit-card', 'pembayaran.php', 'Kewangan', 'Bil & bayaran kaunter'],
    'pengesahan' => ['Pengesahan Bayaran', 'bi-patch-check', 'pengesahan.php', 'Kewangan', 'Semak bukti bayaran pemilik'],
    'sejarah'    => ['Sejarah Pembayaran', 'bi-clock-history', 'sejarah.php', 'Kewangan', 'Transaksi & resit'],
    'tunggakan'  => ['Tunggakan', 'bi-exclamation-triangle', 'tunggakan.php', 'Kewangan', 'Akaun tertunggak & notis'],
    'notifikasi' => ['Notifikasi', 'bi-bell', 'notifikasi.php', 'Lain-lain', 'Makluman & hebahan'],
    'laporan'    => ['Laporan', 'bi-bar-chart-line', 'laporan.php', 'Lain-lain', 'Jana & cetak laporan'],
];

/* --------------------------------------------------------------------------
 * SIMPANAN AKAUN (JSON)
 * ------------------------------------------------------------------------ */
function users_seed()
{
    $now = date('c');
    return [
        'superadmin' => [
            'role' => 'superadmin', 'name' => 'Pentadbir Sistem', 'unit' => 'Unit Teknologi Maklumat',
            'email' => 'superadmin@contoh.mbas', 'status' => 'Aktif', 'perms' => [],
            'password' => password_hash('super123', PASSWORD_DEFAULT), 'created' => $now, 'last_login' => null,
        ],
        'admin' => [
            'role' => 'admin', 'name' => 'Siti Hajar binti Kamal', 'unit' => 'Jabatan Perbendaharaan',
            'email' => 'sitihajar@contoh.mbas', 'status' => 'Aktif',
            'perms' => ['pembayaran', 'pengesahan', 'sejarah', 'tunggakan'],
            'password' => password_hash('admin123', PASSWORD_DEFAULT), 'created' => $now, 'last_login' => null,
            'invited_by' => 'superadmin',
        ],
        '780512025531' => [
            'role' => 'pemilik', 'name' => 'Mohd Ahmad bin Ismail', 'unit' => 'Kedai Runcit Pak Mat',
            'email' => '', 'status' => 'Aktif', 'perms' => [],
            'akaun' => 'AK-100312', 'ic' => '780512-02-5531',
            'password' => password_hash('pemilik123', PASSWORD_DEFAULT), 'created' => $now, 'last_login' => null,
        ],
    ];
}

function users_load()
{
    if (!is_file(USERS_FILE)) {
        if (!is_dir(dirname(USERS_FILE))) mkdir(dirname(USERS_FILE), 0775, true);
        users_save(users_seed());
    }
    $data = json_decode((string)file_get_contents(USERS_FILE), true);
    return is_array($data) ? $data : [];
}

function users_save(array $users)
{
    file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

/** Normalkan ID log masuk: huruf kecil; No. KP tanpa sengkang/ruang */
function normalize_login($id)
{
    $id = strtolower(trim((string)$id));
    return preg_match('/^[\d\-\s]+$/', $id) ? preg_replace('/[\-\s]/', '', $id) : $id;
}

/* --------------------------------------------------------------------------
 * SESI
 * ------------------------------------------------------------------------ */
/** Pengguna semasa — dibaca semula dari simpanan supaya perubahan kebenaran berkuat kuasa serta-merta */
function current_user()
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return $cache = null;
    $users = users_load();
    $u = $users[$id] ?? null;
    if (!$u || $u['status'] !== 'Aktif') { // dipadam / dinyahaktif -> tamatkan sesi
        unset($_SESSION['uid']);
        $_SESSION['flash'] = 'Akaun anda tidak lagi aktif. Sila hubungi Super Admin.';
        return $cache = null;
    }
    unset($u['password'], $u['invite_token']);
    return $cache = ['id' => $id] + $u;
}
function user_role()    { return current_user()['role'] ?? null; }
function is_role(...$r) { return in_array(user_role(), $r, true); }
function home_for($role) { return $role === 'pemilik' ? 'portal.php' : 'dashboard.php'; }

/** Adakah pengguna semasa dibenarkan mencapai modul ini? */
function can($module)
{
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'superadmin') return true;
    if ($u['role'] === 'admin') return $module === 'dashboard' || in_array($module, $u['perms'] ?? [], true);
    return false;
}
/** Benar jika ada sekurang-kurangnya satu modul */
function can_any(array $modules) { foreach ($modules as $m) if (can($m)) return true; return false; }

function deny_to_home($msg = 'Anda tidak mempunyai kebenaran untuk mencapai halaman tersebut.')
{
    $_SESSION['flash'] = $msg;
    header('Location: ' . home_for(user_role())); exit;
}

/**
 * Kawalan akses halaman.
 * $allow : peranan yang dibenarkan
 * $perm  : modul (atau senarai modul — cukup satu) yang diperlukan oleh Admin
 */
function require_access(array $allow, $perm = null)
{
    $u = current_user();
    if (!$u) { header('Location: login.php'); exit; }
    if (!in_array($u['role'], $allow, true)) deny_to_home();
    if ($perm !== null && $u['role'] === 'admin' && !can_any((array)$perm)) deny_to_home();
}

/* --------------------------------------------------------------------------
 * CSRF
 * ------------------------------------------------------------------------ */
function csrf_token()
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check()
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400); exit('Permintaan tidak sah (CSRF). Sila muat semula halaman.');
    }
}

/** Mesej sekali papar. $type: warn | ok */
function flash()
{
    if (empty($_SESSION['flash'])) return '';
    $m = $_SESSION['flash']; unset($_SESSION['flash']);
    $ok = ($_SESSION['flash_type'] ?? '') === 'ok'; unset($_SESSION['flash_type']);
    return '<div class="alert-mbas ' . ($ok ? 'ok' : 'warn') . ' mb-4"><i class="bi ' . ($ok ? 'bi-check-circle-fill' : 'bi-info-circle-fill') . '"></i><div>' . $m . '</div></div>';
}
function set_flash($html, $ok = true) { $_SESSION['flash'] = $html; $_SESSION['flash_type'] = $ok ? 'ok' : 'warn'; }

/* --------------------------------------------------------------------------
 * MENU SIDEBAR MENGIKUT PERANAN & KEBENARAN
 * ------------------------------------------------------------------------ */
function menu_for($user)
{
    global $MODULES;
    if ($user['role'] === 'pemilik') {
        return [
            'Utama' => [
                'portal'          => ['Dashboard Saya', 'bi-grid-1x2', 'portal.php'],
                'premis-saya'     => ['Premis Saya', 'bi-shop', 'premis-saya.php'],
            ],
            'Bayaran' => [
                'bil'             => ['Bil Bulanan', 'bi-receipt', 'bil.php'],
                'bayar'           => ['Buat Pembayaran', 'bi-credit-card', 'bayar.php'],
                'sejarah-saya'    => ['Sejarah & Resit', 'bi-clock-history', 'sejarah-saya.php'],
                'tunggakan-saya'  => ['Tunggakan Saya', 'bi-exclamation-triangle', 'tunggakan-saya.php'],
            ],
            'Akaun' => [
                'notifikasi-saya' => ['Notifikasi', 'bi-bell', 'notifikasi-saya.php'],
                'profil'          => ['Profil Saya', 'bi-person-circle', 'profil.php'],
            ],
        ];
    }

    $menu = ['Utama' => ['dashboard' => ['Dashboard', 'bi-grid-1x2', 'dashboard.php']]];
    foreach ($MODULES as $key => [$label, $icon, $file, $group]) {
        if (can($key)) $menu[$group][$key] = [$label, $icon, $file];
    }
    if ($user['role'] === 'superadmin') {
        $menu['Pentadbiran'] = [
            'pengguna' => ['Pengurusan Admin', 'bi-person-gear', 'pengguna.php'],
            'tetapan'  => ['Tetapan Sistem', 'bi-gear', 'tetapan.php'],
        ];
    }
    return $menu;
}

/** Kiraan lencana pada menu sidebar (demo) */
$MENU_BADGES = ['tunggakan' => 12, 'pengesahan' => 5, 'tunggakan-saya' => 1];
