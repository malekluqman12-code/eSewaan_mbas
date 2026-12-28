<?php
/**
 * Penghala untuk pelayan pembangunan PHP (php -S) SAHAJA.
 *
 * `php -S` tidak membaca fail .htaccess, jadi folder dalaman perlu disekat di sini
 * (peraturan yang sama seperti .htaccess untuk Apache Laragon).
 * Cara guna:  php -S 127.0.0.1:8765 dev-router.php
 * Tidak digunakan oleh Apache / pelayan sebenar.
 */
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$path = '/' . ltrim(str_replace('\\', '/', $path), '/');

// Folder dalaman, fail tersembunyi (.htaccess, .git, .env) & fail sensitif
if (preg_match('~^/(data|uploads|database|includes|vendor)(/|$)~i', $path)
    || preg_match('~/\.~', $path)
    || preg_match('~\.(sql|log|md|json|lock)$~i', $path)
    || preg_match('~(^|/)_tmp_~i', $path)            // fail ujian sementara
    || basename($path) === 'dev-router.php') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}
return false;   // selebihnya: biar php -S hidangkan fail seperti biasa
