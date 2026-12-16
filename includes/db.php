<?php
/**
 * eSewaan MBAS — Sambungan pangkalan data (PHP PDO + MySQL)
 *
 * Tetapan lalai sepadan dengan Laragon (root, tiada kata laluan).
 * Untuk pelayan lain, ubah nilai di bawah ATAU tetapkan pemboleh ubah
 * persekitaran DB_HOST, DB_NAME, DB_USER, DB_PASS.
 *
 * Cara guna dalam mana-mana fail PHP:
 *     $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
 *     $stmt->execute([$id]);
 *     $row = $stmt->fetch();
 *
 * SENTIASA gunakan prepare() + execute() dengan tanda ? untuk data daripada
 * pengguna. Jangan sambung teks terus ke dalam SQL (elak SQL injection).
 */

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'esewaan_mbas');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

/** Sambungan PDO tunggal (dicipta sekali sahaja bagi setiap permintaan). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // ralat SQL -> exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // hasil sebagai array bernama
            PDO::ATTR_EMULATE_PREPARES   => false,                  // prepared statement sebenar
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $e) {
        // Jangan dedahkan butiran sambungan kepada pengguna; catat dalam log pelayan.
        error_log('[eSewaan MBAS] Sambungan pangkalan data gagal: ' . $e->getMessage());
        http_response_code(503);
        exit('<!doctype html><meta charset="utf-8"><title>eSewaan MBAS</title>'
           . '<div style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:24px;border:1px solid #D8E3EF;border-radius:12px">'
           . '<h2 style="color:#102D4F;margin-top:0">Sistem tidak dapat dicapai</h2>'
           . '<p>Pangkalan data tidak dapat disambungkan. Pastikan MySQL dalam Laragon sedang berjalan, kemudian cuba semula.</p></div>');
    }
    return $pdo;
}

/** Jalankan SQL dengan parameter dan pulangkan PDOStatement. */
function db_run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Satu baris (atau null). */
function db_row(string $sql, array $params = []): ?array
{
    $row = db_run($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Satu nilai (atau null). */
function db_value(string $sql, array $params = [])
{
    $v = db_run($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}
