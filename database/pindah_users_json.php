<?php
/**
 * eSewaan MBAS — Pindah akaun daripada data/users.json ke MySQL (SEKALI SAHAJA)
 *
 * Jalankan daripada terminal Laragon:
 *     php database/pindah_users_json.php
 *
 * - Akaun yang sudah wujud (ID pengguna staf / No. KP pemilik) dikemas kini:
 *   nama, hash kata laluan, status, kebenaran modul, log masuk terakhir.
 * - Akaun yang belum wujud ditambah (termasuk jemputan admin yang masih sah).
 * - Kata laluan TIDAK diubah: hash password_hash() dipindahkan seperti asal.
 * - Selamat dijalankan semula (tiada data berganda).
 * - Fail users.json TIDAK dipadam (kekal sebagai sandaran).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan melalui terminal sahaja.'); }

require __DIR__ . '/../includes/db.php';

$file = __DIR__ . '/../data/users.json';
$json = is_file($file) ? json_decode(file_get_contents($file), true) : null;
if (!is_array($json)) exit("Fail data/users.json tidak dijumpai atau rosak.\n");

$STATUS = ['Aktif' => 'active', 'Dijemput' => 'invited', 'Menunggu' => 'pending_approval', 'Ditolak' => 'rejected', 'Tidak Aktif' => 'inactive'];
$roleId = db_run('SELECT code, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
$dt = fn($iso) => $iso ? date('Y-m-d H:i:s', strtotime($iso)) : null;
$superId = (int)db_value("SELECT id FROM users WHERE username = 'superadmin'");

$pdo = db();
$pdo->beginTransaction();
try {
    foreach ($json as $key => $u) {
        $role = $u['role'];
        $status = $STATUS[$u['status']] ?? 'inactive';
        $verified = in_array($status, ['active', 'pending_approval', 'rejected', 'inactive'], true) ? date('Y-m-d H:i:s') : null;

        if ($role === 'pemilik') {
            $ic = preg_replace('/\D/', '', $u['ic'] ?? $key);
            $uid = db_value('SELECT user_id FROM owners WHERE ic_no = ?', [$ic]);
            if (!$uid) {
                if (empty($u['email'])) { echo "  LANGKAU  $key: pemilik tanpa e-mel (tidak boleh log masuk dengan e-mel)\n"; continue; }
                db_run('INSERT INTO users (role_id, name, email, phone, password_hash, status, email_verified_at, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                       [$roleId['pemilik'], $u['name'], $u['email'], $u['phone'] ?? null, $u['password'], $status, $verified, $dt($u['created'] ?? null) ?? date('Y-m-d H:i:s')]);
                $uid = (int)$pdo->lastInsertId();
                db_run('INSERT INTO owners (user_id, full_name, ic_no, phone) VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)', [$uid, $u['name'], $ic, $u['phone'] ?? null]);
                echo "  TAMBAH   $key (pemilik)\n";
            } else {
                db_run('UPDATE users SET name = ?, password_hash = ?, status = ?, last_login_at = ? WHERE id = ?',
                       [$u['name'], $u['password'], $status, $dt($u['last_login'] ?? null), $uid]);
                echo "  KEMASKINI $key (pemilik)\n";
            }
            continue;
        }

        // Staf (superadmin / admin)
        $uid = db_value('SELECT id FROM users WHERE username = ?', [$key]);
        if ($uid) {
            db_run('UPDATE users SET name = ?, email = ?, position = ?, password_hash = ?, status = ?, last_login_at = ? WHERE id = ?',
                   [$u['name'], $u['email'], $u['unit'] ?? null, $u['password'] ?? null, $status, $dt($u['last_login'] ?? null), $uid]);
            echo "  KEMASKINI $key ($role)\n";
        } else {
            db_run('INSERT INTO users (role_id, name, email, username, password_hash, position, status, email_verified_at, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                   [$roleId[$role], $u['name'], $u['email'], $key, $u['password'] ?? null, $u['unit'] ?? null, $status,
                    $status === 'invited' ? null : $verified, $superId ?: null, $dt($u['created'] ?? null) ?? date('Y-m-d H:i:s')]);
            $uid = (int)$pdo->lastInsertId();
            echo "  TAMBAH   $key ($role)\n";
        }

        if ($role === 'admin') {
            db_run('DELETE FROM user_permissions WHERE user_id = ?', [$uid]);
            foreach ((array)($u['perms'] ?? []) as $code) {
                db_run('INSERT INTO user_permissions (user_id, module_id, granted_by) SELECT ?, id, ? FROM modules WHERE code = ?', [$uid, $superId ?: null, $code]);
            }
        }
        // Jemputan yang belum digunakan: hash SHA-256 sama format -> pautan lama kekal sah
        if ($status === 'invited' && !empty($u['invite_token'])) {
            db_run('INSERT IGNORE INTO user_invitations (user_id, token_hash, expires_at, created_by) VALUES (?, ?, ?, ?)',
                   [$uid, $u['invite_token'], $dt($u['invite_expires'] ?? null) ?? date('Y-m-d H:i:s'), $superId ?: null]);
        }
    }
    $pdo->commit();
    echo "Selesai. Jumlah akaun dalam pangkalan data: " . db_value('SELECT COUNT(*) FROM users') . "\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "GAGAL (tiada perubahan disimpan): " . $e->getMessage() . "\n";
    exit(1);
}
