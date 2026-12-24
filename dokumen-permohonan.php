<?php
/**
 * Paparan dokumen sokongan permohonan secara selamat (folder uploads/ disekat daripada akses terus).
 * Akses: pemohon yang menghantar permohonan tersebut, atau Admin MBAS dengan modul `sewaan`.
 * GET ?id=<application_documents.id>[&muat=1 untuk muat turun]
 */
require_once __DIR__ . '/includes/config.php';
require_access(['admin', 'pemilik'], ['sewaan']);
require_once __DIR__ . '/includes/permohonan.php';

$tidakJumpa = function () { http_response_code(404); exit('Dokumen tidak dijumpai.'); };
if (!permohonan_dokumen_ready()) $tidakJumpa();

$d = db_row('SELECT d.id, d.doc_type, d.file_path, d.mime_type, a.ref_no, a.user_id
               FROM application_documents d JOIN applications a ON a.id = d.application_id
              WHERE d.id = ?', [(int)($_GET['id'] ?? 0)]);
$me = current_user();
if (!$d || ($me['role'] === 'pemilik' && (int)$d['user_id'] !== (int)$me['uid'])) $tidakJumpa();

// Hanya fail di dalam uploads/permohonan/ (elak laluan luar folder)
$base = realpath(__DIR__ . '/uploads/permohonan');
$path = realpath(__DIR__ . '/' . $d['file_path']);
if (!$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) $tidakJumpa();

$types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (!isset($types[$ext])) { http_response_code(415); exit('Jenis fail tidak disokong.'); }

header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
$name = preg_replace('/[^A-Za-z0-9\-]/', '', $d['ref_no']) . '-' . $d['doc_type'] . '.' . $ext;
header('Content-Disposition: ' . (!empty($_GET['muat']) ? 'attachment' : 'inline') . '; filename="' . $name . '"');
readfile($path);
