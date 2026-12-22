<?php
/**
 * Paparan fail bukti bayaran secara selamat (folder uploads/ disekat daripada akses terus).
 * Akses: staf dengan modul pengesahan / pembayaran / sejarah, atau pemilik yang menghantar bayaran tersebut.
 * GET ?id=<payment id>[&muat=1 untuk muat turun]
 */
require_once __DIR__ . '/includes/config.php';
require_access(['superadmin', 'admin', 'pemilik'], ['pengesahan', 'pembayaran', 'sejarah']);

$id = (int)($_GET['id'] ?? 0);
$p = db_row('SELECT py.id, py.payment_ref, py.proof_file, r.owner_id, o.user_id AS owner_uid
               FROM payments py JOIN rentals r ON r.id = py.rental_id JOIN owners o ON o.id = r.owner_id
              WHERE py.id = ?', [$id]);
$me = current_user();
if (!$p || ($me['role'] === 'pemilik' && (int)$p['owner_uid'] !== (int)$me['uid'])) {
    http_response_code(404); exit('Fail bukti tidak dijumpai.');
}
$rel = (string)$p['proof_file'];
$base = realpath(__DIR__ . '/uploads/bukti');
$path = $rel !== '' ? realpath(__DIR__ . '/' . $rel) : false;
// Hanya fail di dalam uploads/bukti/ (elak laluan luar folder)
if (!$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404); exit('Fail bukti tidak dijumpai pada pelayan.');
}
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (!isset($types[$ext])) { http_response_code(415); exit('Jenis fail tidak disokong.'); }

header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
$name = preg_replace('/[^A-Za-z0-9\-]/', '', $p['payment_ref']) . '.' . $ext;
header('Content-Disposition: ' . (!empty($_GET['muat']) ? 'attachment' : 'inline') . '; filename="bukti-' . $name . '"');
readfile($path);
