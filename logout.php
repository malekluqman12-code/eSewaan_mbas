<?php
/**
 * Log keluar — POST + token CSRF sahaja (butang Log Keluar dalam includes/header.php).
 * GET atau token tidak sah: sesi TIDAK ditamatkan (elak log keluar paksa melalui pautan / imej dari laman lain);
 * pengguna dibawa semula ke halaman utama peranan (atau login.php jika tiada sesi).
 */
require_once __DIR__ . '/includes/config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    header('Location: ' . (current_user() ? home_for(user_role()) : 'login.php'));
    exit;
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header('Location: login.php');
exit;
