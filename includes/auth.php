<?php
/**
 * eSewaan MBAS — Pengesahan, peranan & kebenaran modul
 *
 * Peranan:
 *   admin      — Admin MBAS (Dashboard & Semakan Permohonan, ikut modul yang dibenarkan)
 *   pemilik    — Pemohon (portal pemohon, data sendiri sahaja)
 *
 * Peranan `superadmin` TIDAK LAGI DIGUNAKAN (keputusan client: hanya dua peranan).
 * Rekod akaun & peranan dikekalkan dalam pangkalan data, tetapi akaun tersebut
 * tidak boleh log masuk dan sesi sedia ada ditamatkan (lihat current_user()).
 *
 * Akaun disimpan dalam pangkalan data MySQL (jadual users, roles, owners,
 * user_permissions, user_invitations). Kata laluan disimpan sebagai hash
 * (password_hash). Fail data/users.json lama tidak lagi digunakan.
 */

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', '2100');   // ≥ SESI_TAMAT_MINIT (30 minit) + margin; tamat sebenar dikawal dalam current_user()
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

define('INVITE_DAYS', 7);
/** Tamat sesi automatik selepas tempoh tanpa aktiviti (minit). Pengguna yang masih aktif tidak terjejas. */
const SESI_TAMAT_MINIT = 30;

/** Status dalam pangkalan data -> label BM yang dipaparkan (sama seperti sebelum ini). */
const STATUS_BM = [
    'active'           => 'Aktif',
    'invited'          => 'Dijemput',
    'pending_otp'      => 'Belum Disahkan',
    'pending_approval' => 'Menunggu',
    'rejected'         => 'Ditolak',
    'inactive'         => 'Tidak Aktif',
];

$ROLES = [
    'superadmin' => 'Super Admin',   // label untuk rekod lama sahaja — peranan tidak lagi digunakan
    'admin'      => 'Admin MBAS',
    'pemilik'    => 'Pemohon',          // kod DB kekal 'pemilik'; dipaparkan sebagai Pemohon
];
const STAFF = ['admin'];
/** Peranan yang dibenarkan menggunakan sistem. Akaun peranan lain (cth. superadmin) disekat sepenuhnya. */
const PERANAN_AKTIF = ['admin', 'pemilik'];
function peranan_dibenarkan($role) { return in_array($role, PERANAN_AKTIF, true); }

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
 * AKAUN (MySQL)
 *
 * users_load() memulangkan akaun dalam BENTUK YANG SAMA seperti fail JSON
 * dahulu, supaya halaman yang hanya membaca (header, dashboard, senarai)
 * tidak perlu diubah:
 *   [kunci => ['id','uid','role','name','unit','email','phone','status',
 *              'perms','akaun','ic','created','last_login','invite_expires']]
 * Kunci: ID pengguna bagi staf (cth. "admin"), No. KP bagi pemilik.
 * 'uid' ialah users.id dalam pangkalan data.
 * ------------------------------------------------------------------------ */
const USER_SQL = "
    SELECT u.id, u.name, u.email, u.username, u.phone, u.position, u.status, u.password_hash,
           u.email_verified_at, u.last_login_at, u.created_at, r.code AS role,
           o.id AS owner_id, o.ic_no, o.rejection_reason,
           (SELECT GROUP_CONCAT(m.code ORDER BY m.sort_order) FROM user_permissions up
              JOIN modules m ON m.id = up.module_id WHERE up.user_id = u.id) AS perms,
           (SELECT MAX(i.expires_at) FROM user_invitations i
             WHERE i.user_id = u.id AND i.used_at IS NULL) AS invite_expires,
           (SELECT CONCAT(rt.account_no, '|', rt.business_name) FROM rentals rt WHERE rt.owner_id = o.id
             ORDER BY rt.status = 'active' DESC, rt.end_date DESC LIMIT 1) AS rental
      FROM users u
      JOIN roles r ON r.id = u.role_id
      LEFT JOIN owners o ON o.user_id = u.id";

/** Tukar satu baris pangkalan data kepada bentuk akaun yang digunakan halaman. */
function user_shape(array $r)
{
    [$akaun, $biz] = array_pad(explode('|', (string)$r['rental'], 2), 2, '');
    $ic = (string)$r['ic_no'];
    $key = $r['role'] === 'pemilik' ? ($ic !== '' ? $ic : 'u' . $r['id']) : (string)$r['username'];
    return [
        'id'             => $key,
        'uid'            => (int)$r['id'],
        'role'           => $r['role'],
        'name'           => $r['name'],
        'unit'           => $r['role'] === 'pemilik' ? $biz : (string)$r['position'],
        'email'          => (string)$r['email'],
        'phone'          => (string)$r['phone'],
        'status'         => STATUS_BM[$r['status']] ?? $r['status'],
        'status_code'    => $r['status'],
        'perms'          => $r['perms'] ? explode(',', $r['perms']) : [],
        'akaun'          => $akaun,
        'ic'             => $ic !== '' ? substr($ic, 0, 6) . '-' . substr($ic, 6, 2) . '-' . substr($ic, 8) : '',
        'owner_id'       => $r['owner_id'] ? (int)$r['owner_id'] : null,
        'reject_reason'  => (string)$r['rejection_reason'],
        'email_verified' => $r['email_verified_at'],
        'created'        => $r['created_at'],
        'last_login'     => $r['last_login_at'],
        'invite_expires' => $r['invite_expires'],
    ];
}

/** Semua akaun (bentuk sama seperti JSON dahulu), dikunci mengikut ID log masuk. */
function users_load()
{
    $out = [];
    foreach (db_run(USER_SQL . ' ORDER BY u.id')->fetchAll() as $r) {
        $u = user_shape($r);
        $out[$u['id']] = $u;
    }
    return $out;
}

/** Satu akaun mengikut users.id (atau null). */
function user_by_id($uid)
{
    $r = db_row(USER_SQL . ' WHERE u.id = ?', [(int)$uid]);
    return $r ? user_shape($r) : null;
}

/** Satu akaun mengikut kunci (ID pengguna staf / No. KP pemilik), atau null. */
function user_by_key($key)
{
    $key = normalize_login($key);
    $r = ctype_digit($key) && strlen($key) === 12
        ? db_row(USER_SQL . ' WHERE o.ic_no = ?', [$key])
        : db_row(USER_SQL . ' WHERE u.username = ?', [$key]);
    return $r ? user_shape($r) : null;
}

/**
 * Cari akaun untuk log masuk. Pulangkan baris mentah (termasuk password_hash).
 *  - mengandungi "@"  -> e-mel (semua peranan)
 *  - 12 digit         -> No. KP pemilik
 *  - lain-lain        -> ID pengguna staf
 */
function user_for_login($login)
{
    $login = trim((string)$login);
    if (strpos($login, '@') !== false) return db_row(USER_SQL . ' WHERE u.email = ?', [$login]);
    $key = normalize_login($login);
    if (ctype_digit($key) && strlen($key) === 12) return db_row(USER_SQL . ' WHERE o.ic_no = ?', [$key]);
    return $key === '' ? null : db_row(USER_SQL . ' WHERE u.username = ?', [$key]);
}

/** Normalkan ID log masuk: huruf kecil; No. KP tanpa sengkang/ruang */
function normalize_login($id)
{
    $id = strtolower(trim((string)$id));
    return preg_match('/^[\d\-\s]+$/', $id) ? preg_replace('/[\-\s]/', '', $id) : $id;
}

/* --------------------------------------------------------------------------
 * HAD PERCUBAAN LOG MASUK (pelayan) — direkod dalam audit_logs (tindakan 'login.failed').
 * 5 kata laluan salah dalam 15 minit → log masuk disekat 15 minit dari percubaan terakhir.
 * Kunci = akaun (users.id) jika wujud — sama ada guna ID, e-mel atau No. KP; jika tidak wujud,
 * ID yang ditaip (dinormalkan). Mesej sama bagi kedua-duanya supaya kewujudan akaun tidak didedahkan.
 * Log masuk yang berjaya menetapkan semula kiraan. Tiada jadual baharu diperlukan.
 * ------------------------------------------------------------------------ */
const LOGIN_MAX_GAGAL = 5;
const LOGIN_KUNCI_MINIT = 15;

/** [syarat SQL, parameter] bagi kunci percubaan log masuk. */
function login_kunci_sql($login, $acc)
{
    if ($acc) {
        return ["record_id = ? AND created_at > COALESCE((SELECT MAX(s.created_at) FROM audit_logs s WHERE s.action = 'login' AND s.user_id = ?), '1970-01-01')",
                [(int)$acc['id'], (int)$acc['id']]];
    }
    return ["record_id IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.id')) = ?", [login_kunci_id($login)]];
}
function login_kunci_id($login) { return mb_substr(normalize_login($login), 0, 100); }

/** Baki minit sekatan log masuk (0 = tidak disekat). */
function login_baki_sekatan($login, $acc)
{
    [$w, $args] = login_kunci_sql($login, $acc);
    $r = db_row("SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, NOW(), MAX(created_at) + INTERVAL " . LOGIN_KUNCI_MINIT . " MINUTE) AS baki
                   FROM audit_logs
                  WHERE action = 'login.failed' AND table_name = 'users'
                    AND created_at > NOW() - INTERVAL " . LOGIN_KUNCI_MINIT . " MINUTE AND $w", $args);
    return ((int)$r['n'] >= LOGIN_MAX_GAGAL && (int)$r['baki'] > 0) ? (int)ceil($r['baki'] / 60) : 0;
}

/** Rekod satu percubaan kata laluan salah. */
function login_catat_gagal($login, $acc)
{
    audit_log('login.failed', 'users', $acc ? (int)$acc['id'] : null, null, ['id' => login_kunci_id($login)]);
}

/** Mesej sekatan (sama bagi akaun wujud / tidak wujud). */
function login_mesej_sekatan($minit)
{
    return sprintf(t('Terlalu banyak percubaan log masuk yang gagal. Sila cuba lagi selepas %d minit.'), $minit);
}

/** ID peranan dalam jadual roles. */
function role_id($code)
{
    static $ids = null;
    if ($ids === null) $ids = db_run('SELECT code, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (int)($ids[$code] ?? 0);
}

/** Simpan modul yang dibenarkan untuk seorang admin (ganti senarai lama). */
function user_set_perms($uid, array $codes, $grantedBy = null)
{
    db_run('DELETE FROM user_permissions WHERE user_id = ?', [$uid]);
    if (!$codes) return;
    $in = implode(',', array_fill(0, count($codes), '?'));
    db_run("INSERT INTO user_permissions (user_id, module_id, granted_by)
            SELECT ?, id, ? FROM modules WHERE code IN ($in)", array_merge([$uid, $grantedBy], $codes));
}

/** Catat jejak audit (tidak menghentikan proses jika gagal). */
function audit_log($action, $table = null, $recordId = null, $old = null, $new = null, $userId = null)
{
    try {
        db_run('INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            $userId ?? (current_user()['uid'] ?? null), $action, $table, $recordId,
            $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
            $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? null, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    } catch (Throwable $e) {
        error_log('[eSewaan MBAS] audit_log gagal: ' . $e->getMessage());
    }
}

/* --------------------------------------------------------------------------
 * SESI
 * ------------------------------------------------------------------------ */
/** Log masuk: simpan users.id dalam sesi. */
function login_user($uid)
{
    $u = user_by_id($uid);
    if (!$u || !peranan_dibenarkan($u['role'])) {            // pertahanan kedua: peranan tidak sah tidak boleh log masuk
        audit_log('login.blocked_role', 'users', (int)$uid, null, ['role' => $u['role'] ?? null], (int)$uid);
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$uid;
    $_SESSION['aktiviti_terakhir'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));   // token CSRF baharu selepas log masuk
    db_run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [(int)$uid]);
    audit_log('login', 'users', (int)$uid, null, null, (int)$uid);
    return true;
}

/** Pengguna semasa — dibaca semula dari pangkalan data supaya perubahan kebenaran berkuat kuasa serta-merta */
function current_user()
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $uid = $_SESSION['uid'] ?? null;
    if (!is_int($uid)) {                       // tiada sesi / sesi format lama (JSON)
        unset($_SESSION['uid']);
        return $cache = null;
    }
    // Tamat sesi automatik selepas SESI_TAMAT_MINIT tanpa sebarang permintaan ke pelayan
    $terakhir = (int)($_SESSION['aktiviti_terakhir'] ?? time());
    if (time() - $terakhir > SESI_TAMAT_MINIT * 60) {
        audit_log('logout.timeout', 'users', $uid, null, ['minit_tidak_aktif' => intdiv(time() - $terakhir, 60)], $uid);
        unset($_SESSION['uid'], $_SESSION['aktiviti_terakhir']);
        session_regenerate_id(true);
        $_SESSION['flash'] = 'Sesi anda telah tamat kerana tiada aktiviti. Sila log masuk semula.';
        return $cache = null;
    }
    $_SESSION['aktiviti_terakhir'] = time();
    $u = user_by_id($uid);
    if (!$u || $u['status_code'] !== 'active') { // dipadam / dinyahaktif -> tamatkan sesi
        unset($_SESSION['uid']);
        $_SESSION['flash'] = 'Akaun anda tidak lagi aktif. Sila hubungi pihak pentadbiran MBAS.';
        return $cache = null;
    }
    if (!peranan_dibenarkan($u['role'])) {        // cth. Super Admin — sesi sedia ada ditamatkan serta-merta
        audit_log('access.blocked_role', 'users', $u['uid'], null, ['role' => $u['role'], 'page' => basename((string)($_SERVER['SCRIPT_NAME'] ?? ''))], $u['uid']);
        unset($_SESSION['uid']);
        session_regenerate_id(true);
        $_SESSION['flash'] = 'Peranan akaun ini tidak lagi digunakan dalam sistem eSewaan MBAS.';
        return $cache = null;
    }
    return $cache = $u;
}
function user_role()    { return current_user()['role'] ?? null; }
function is_role(...$r) { return in_array(user_role(), $r, true); }
function home_for($role) { return $role === 'pemilik' ? 'portal.php' : 'dashboard.php'; }

/** Adakah pengguna semasa dibenarkan mencapai modul ini? */
function can($module)
{
    $u = current_user();
    if (!$u) return false;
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
/** Token CSRF sesi (256-bit, random_bytes). Dijana apabila borang pertama dipaparkan. */
function csrf_token()
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
/**
 * Adakah token POST sah? Token sesi MESTI wujud (≥ 32 aksara) dan sepadan — token kosong, tiada token
 * atau sesi tanpa token sentiasa ditolak (sebelum ini '' === '' dianggap sah).
 */
function csrf_valid()
{
    $s = $_SESSION['csrf'] ?? '';
    $p = $_POST['csrf'] ?? '';
    return is_string($s) && is_string($p) && strlen($s) >= 32 && $p !== '' && hash_equals($s, $p);
}
function csrf_check()
{
    if (!csrf_valid()) {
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
        // Menu Pemohon (skop Rumah Kedai MBAS: permohonan sahaja; tiada bayaran dalam talian)
        return [
            'Utama' => [
                'portal'            => ['Dashboard', 'bi-grid-1x2', 'portal.php'],
                'cari-lot'          => ['Cari Lot Rumah Kedai', 'bi-search', 'cari-lot.php'],
            ],
            'Permohonan' => [
                'permohonan-baharu' => ['Permohonan Baharu', 'bi-file-earmark-plus', 'permohonan-baharu.php'],
                'permohonan-saya'   => ['Permohonan Saya', 'bi-clipboard-check', 'permohonan-saya.php'],
            ],
            'Akaun' => [
                'profil'            => ['Profil Saya', 'bi-person-circle', 'profil.php'],
            ],
        ];
    }

    $menu = ['Utama' => ['dashboard' => ['Dashboard', 'bi-grid-1x2', 'dashboard.php']]];
    // Admin MBAS (skop Rumah Kedai MBAS): Dashboard + Semakan Permohonan SAHAJA.
    // Semakan permohonan memerlukan modul `sewaan`. Notifikasi dicapai melalui loceng di topbar.
    if ($user['role'] === 'admin') {
        if (can('sewaan')) $menu['Permohonan'] = [
            'permohonan'       => ['Semakan Permohonan', 'bi-clipboard-check', 'permohonan.php'],
            'arkib-permohonan' => ['Permohonan Disimpan', 'bi-archive', 'arkib-permohonan.php'],
        ];
        return $menu;
    }
    // Peranan lain (cth. Super Admin) tidak lagi digunakan — tiada menu.
    return [];
}

/** Lencana menu sidebar (kiraan sebenar diisi oleh includes/header.php) */
$MENU_BADGES = [];   // diisi dengan kiraan sebenar dalam includes/header.php
