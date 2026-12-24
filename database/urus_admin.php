<?php
/**
 * eSewaan MBAS — Skrip pentadbiran akaun Admin MBAS (UNTUK PIHAK IT SAHAJA)
 *
 * Tiada menu / halaman web untuk mencipta atau mengurus akaun Admin MBAS.
 * Skrip ini hanya boleh dijalankan melalui terminal di pelayan (bukan melalui web —
 * folder database/ disekat oleh .htaccess dan dev-router.php, dan skrip menolak SAPI selain CLI).
 *
 * Penggunaan (dari folder projek):
 *   php database/urus_admin.php senarai
 *   php database/urus_admin.php cipta --id=siti.hajar --nama="Siti Hajar binti Kamal" --emel=siti@mbas.gov.my [--jawatan="Unit Harta"] [--telefon=0123456789]
 *   php database/urus_admin.php kata-laluan --id=siti.hajar
 *   php database/urus_admin.php nyahaktif --id=siti.hajar
 *   php database/urus_admin.php aktif --id=siti.hajar
 *
 * Pilihan tambahan:
 *   --stdin   baca kata laluan daripada input (2 baris: kata laluan & ulang). Tanpa --stdin,
 *             kata laluan sementara yang kuat dijana dan dipaparkan SEKALI sahaja.
 *   --ya      langkau soalan pengesahan (untuk automasi). Tanpa --ya, skrip meminta "YA".
 *
 * Database sasaran: DB_NAME daripada pemboleh ubah persekitaran (lalai: esewaan_mbas).
 *   Contoh ujian (Git Bash):  DB_NAME=esewaan_mbas_ujian2 php database/urus_admin.php senarai
 *
 * Peraturan keselamatan:
 *  - Hanya akaun berperanan `admin` (Admin MBAS) boleh dicipta / diurus. Akaun Pemohon dan
 *    akaun Super Admin lama TIDAK boleh disentuh oleh skrip ini.
 *  - Tiada pemadaman akaun — gunakan `nyahaktif` (sesi aktif tamat serta-merta kerana
 *    sistem menyemak status akaun pada setiap permintaan).
 *  - Kata laluan tidak pernah diterima melalui argumen baris arahan (elak sejarah terminal)
 *    dan disimpan sebagai hash password_hash().
 *  - Admin baharu diberi modul `sewaan` (Semakan Permohonan).
 *  - Setiap tindakan direkodkan dalam audit_logs (pelaku: pengguna sistem operasi).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan melalui terminal sahaja.'); }

require __DIR__ . '/../includes/db.php';

const MODUL_ADMIN = ['sewaan'];               // modul yang diperlukan untuk Semakan Permohonan

function keluar($msg, $code = 1) { fwrite($code ? STDERR : STDOUT, $msg . "\n"); exit($code); }

/** Hurai --kunci=nilai dan bendera --kunci */
function hurai_argumen(array $argv)
{
    $opt = [];
    foreach (array_slice($argv, 2) as $a) {
        if (!preg_match('/^--([a-z\-]+)(?:=(.*))?$/s', $a, $m)) keluar("Argumen tidak sah: $a");
        $opt[$m[1]] = $m[2] ?? true;
    }
    return $opt;
}

function sahkan_tindakan(array $opt, $soalan)
{
    if (!empty($opt['ya'])) return;
    echo $soalan . "\nDatabase: " . DB_NAME . "\nTaip YA untuk teruskan: ";
    if (trim((string)fgets(STDIN)) !== 'YA') keluar('Dibatalkan. Tiada perubahan dibuat.');
}

function semak_kata_laluan($p)
{
    if (strlen($p) < 8 || !preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) {
        keluar('Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.');
    }
}

/** Kata laluan: dibaca daripada STDIN (--stdin) atau dijana secara rawak. Pulangkan [kata laluan, dijana?]. */
function dapatkan_kata_laluan(array $opt)
{
    if (!empty($opt['stdin'])) {
        if (empty($opt['ya'])) echo "Kata laluan baharu: ";
        $p1 = rtrim((string)fgets(STDIN), "\r\n");
        if (empty($opt['ya'])) echo "Ulang kata laluan: ";
        $p2 = rtrim((string)fgets(STDIN), "\r\n");
        if ($p1 !== $p2) keluar('Kata laluan tidak sepadan.');
        semak_kata_laluan($p1);
        return [$p1, false];
    }
    $abjad = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    do {
        $p = '';
        for ($i = 0; $i < 14; $i++) $p .= $abjad[random_int(0, strlen($abjad) - 1)];
    } while (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p));
    return [$p, true];
}

/** Akaun Admin MBAS mengikut ID log masuk (hanya peranan admin). */
function admin_ikut_id($id)
{
    $id = strtolower(trim((string)$id));
    if ($id === '') keluar('Sila nyatakan --id=<ID log masuk>.');
    $r = db_row("SELECT u.id, u.username, u.name, u.email, u.status, r.code AS role
                   FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ?", [$id]);
    if (!$r) keluar("Akaun '$id' tidak dijumpai.");
    if ($r['role'] !== 'admin') keluar("Akaun '$id' bukan Admin MBAS. Skrip ini hanya mengurus akaun Admin MBAS.");
    return $r;
}

function audit($action, $uid, $old, $new)
{
    $new = (array)$new + ['oleh' => 'CLI:' . (get_current_user() ?: 'tidak diketahui')];
    db_run('INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
            VALUES (NULL, ?, ?, ?, ?, ?, NULL, ?)', [
        $action, 'users', (int)$uid,
        $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
        json_encode($new, JSON_UNESCAPED_UNICODE), 'urus_admin.php (CLI)',
    ]);
}

function papar_kata_laluan($p, $dijana)
{
    if (!$dijana) { echo "Kata laluan telah ditetapkan.\n"; return; }
    echo "Kata laluan sementara (dipaparkan SEKALI sahaja — serahkan secara selamat):\n    $p\n";
    echo "Minta pengguna menukarnya selepas log masuk (menu profil > Tukar Kata Laluan).\n";
}

$cmd = $argv[1] ?? '';
$opt = hurai_argumen($argv);

// Hanya pilihan yang dikenali bagi setiap arahan diterima (elak salah faham, cth. --kata-laluan=... diabaikan senyap)
const PILIHAN = [
    'senarai'     => [],
    'cipta'       => ['id', 'nama', 'emel', 'jawatan', 'telefon', 'stdin', 'ya'],
    'kata-laluan' => ['id', 'stdin', 'ya'],
    'nyahaktif'   => ['id', 'ya'],
    'aktif'       => ['id', 'ya'],
];
if (isset(PILIHAN[$cmd])) {
    if (isset($opt['kata-laluan']) || isset($opt['password'])) {
        keluar('Kata laluan tidak boleh diberi melalui argumen (akan tersimpan dalam sejarah terminal). Gunakan --stdin atau biarkan skrip menjana kata laluan sementara.');
    }
    foreach (array_keys($opt) as $k) {
        if (!in_array($k, PILIHAN[$cmd], true)) keluar("Pilihan tidak dikenali bagi '$cmd': --$k");
    }
}

switch ($cmd) {
case 'senarai':
    $rows = db_run("SELECT u.username, u.name, u.email, u.status, u.last_login_at,
                           (SELECT GROUP_CONCAT(m.code) FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = u.id) AS modul
                      FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' ORDER BY u.username")->fetchAll();
    echo "Akaun Admin MBAS (" . DB_NAME . "): " . count($rows) . "\n";
    foreach ($rows as $r) {
        printf("  %-16s %-10s %-32s %s | modul: %s | log masuk terakhir: %s\n", $r['username'], $r['status'], $r['email'], $r['name'],
               $r['modul'] ?: '-', $r['last_login_at'] ?: '-');
    }
    break;

case 'cipta':
    $id    = strtolower(trim((string)($opt['id'] ?? '')));
    $nama  = trim((string)($opt['nama'] ?? ''));
    $emel  = strtolower(trim((string)($opt['emel'] ?? '')));
    $jaw   = trim((string)($opt['jawatan'] ?? ''));
    $tel   = preg_replace('/[^\d+]/', '', (string)($opt['telefon'] ?? ''));
    if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,29}$/', $id)) keluar('ID log masuk mesti 3–30 aksara: huruf kecil, nombor, titik, sengkang atau garis bawah.');
    if (ctype_digit($id)) keluar('ID log masuk tidak boleh nombor sahaja (dikhaskan untuk No. KP Pemohon).');
    if (mb_strlen($nama) < 3 || mb_strlen($nama) > 150) keluar('Sila nyatakan --nama="Nama penuh" (3–150 aksara).');
    if (!filter_var($emel, FILTER_VALIDATE_EMAIL)) keluar('Sila nyatakan --emel yang sah.');
    if (db_value('SELECT 1 FROM users WHERE username = ?', [$id])) keluar("ID log masuk '$id' telah digunakan.");
    if (db_value('SELECT 1 FROM users WHERE LOWER(email) = ?', [$emel])) keluar("E-mel '$emel' telah digunakan.");
    sahkan_tindakan($opt, "Cipta akaun Admin MBAS '$id' ($nama, $emel)?");
    [$pw, $dijana] = dapatkan_kata_laluan($opt);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        db_run("INSERT INTO users (role_id, name, email, username, password_hash, phone, position, status, email_verified_at)
                VALUES ((SELECT id FROM roles WHERE code = 'admin'), ?, ?, ?, ?, ?, ?, 'active', NOW())",
               [$nama, $emel, $id, password_hash($pw, PASSWORD_DEFAULT), $tel !== '' ? $tel : null, $jaw !== '' ? $jaw : null]);
        $uid = (int)$pdo->lastInsertId();
        foreach (MODUL_ADMIN as $m) {
            db_run('INSERT INTO user_permissions (user_id, module_id) SELECT ?, id FROM modules WHERE code = ?', [$uid, $m]);
        }
        audit('admin.cli_create', $uid, null, ['username' => $id, 'name' => $nama, 'email' => $emel, 'status' => 'active', 'modul' => MODUL_ADMIN]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        keluar('Gagal mencipta akaun: ' . $e->getMessage());
    }
    echo "Akaun Admin MBAS '$id' dicipta (aktif, modul: " . implode(', ', MODUL_ADMIN) . ").\n";
    papar_kata_laluan($pw, $dijana);
    break;

case 'kata-laluan':
    $a = admin_ikut_id($opt['id'] ?? '');
    sahkan_tindakan($opt, "Tetapkan semula kata laluan Admin MBAS '{$a['username']}' ({$a['name']})?");
    [$pw, $dijana] = dapatkan_kata_laluan($opt);
    $pdo = db();
    $pdo->beginTransaction();
    db_run("UPDATE users SET password_hash = ? WHERE id = ? AND role_id = (SELECT id FROM roles WHERE code = 'admin')",
           [password_hash($pw, PASSWORD_DEFAULT), $a['id']]);
    // Akaun jemputan lama (belum aktif): aktifkan & tutup pautan jemputan. Akaun `inactive` kekal tidak aktif.
    if ($a['status'] === 'invited') {
        db_run("UPDATE users SET status = 'active', email_verified_at = NOW() WHERE id = ? AND status = 'invited'", [$a['id']]);
        db_run('UPDATE user_invitations SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$a['id']]);
    }
    audit('admin.cli_password_reset', $a['id'], ['status' => $a['status']],
          ['username' => $a['username'], 'status' => $a['status'] === 'invited' ? 'active' : $a['status']]);
    $pdo->commit();
    echo "Kata laluan '{$a['username']}' ditetapkan semula." . ($a['status'] === 'invited' ? " Akaun jemputan kini aktif." : '') .
         ($a['status'] === 'inactive' ? " (Akaun masih TIDAK AKTIF — gunakan 'aktif' untuk mengaktifkannya.)" : '') . "\n";
    papar_kata_laluan($pw, $dijana);
    break;

case 'nyahaktif':
case 'aktif':
    $a = admin_ikut_id($opt['id'] ?? '');
    $baru = $cmd === 'aktif' ? 'active' : 'inactive';
    if ($cmd === 'aktif' && !in_array($a['status'], ['inactive', 'active'], true)) {
        keluar("Akaun '{$a['username']}' berstatus '{$a['status']}'. Gunakan 'kata-laluan' untuk menetapkan kata laluan dan mengaktifkannya.");
    }
    if ($a['status'] === $baru) keluar("Akaun '{$a['username']}' sudah berstatus '$baru'. Tiada perubahan.", 0);
    sahkan_tindakan($opt, ($cmd === 'aktif' ? 'Aktifkan' : 'Nyahaktifkan') . " akaun Admin MBAS '{$a['username']}' ({$a['name']})?");
    db_run("UPDATE users SET status = ? WHERE id = ? AND role_id = (SELECT id FROM roles WHERE code = 'admin')", [$baru, $a['id']]);
    audit($cmd === 'aktif' ? 'admin.cli_activate' : 'admin.cli_deactivate', $a['id'], ['status' => $a['status']], ['status' => $baru]);
    echo "Akaun '{$a['username']}' kini berstatus '$baru'.\n";
    break;

default:
    keluar("Arahan: senarai | cipta | kata-laluan | nyahaktif | aktif\nLihat komen di atas fail ini untuk contoh penggunaan.");
}
