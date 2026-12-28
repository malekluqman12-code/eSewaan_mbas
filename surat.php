<?php
/**
 * Surat Kelulusan / Surat Tawaran — paparan & muat turun PDF secara selamat.
 *  GET ?id=<application_letters.id>[&muat=1]  : surat yang telah dijana
 *        - Admin MBAS (modul `sewaan`): semua surat termasuk yang dibatalkan (sejarah)
 *        - Pemohon: hanya surat AKTIF bagi permohonan miliknya sendiri; selain itu 404
 *  GET ?pratonton=<applications.id>&jenis=kelulusan|tawaran : pratonton PDF (Admin sahaja,
 *        permohonan Lulus sahaja). Tidak disimpan & tiada rekod dicipta.
 * Fail PDF disimpan di uploads/surat/ (akses web terus disekat) dan dihantar di sini selepas
 * semakan kebenaran & integriti (SHA-256). Setiap paparan / muat turun direkod dalam audit log.
 */
require_once __DIR__ . '/includes/config.php';
require_access(['admin', 'pemilik'], ['sewaan']);
require_once __DIR__ . '/includes/surat.php';

$me = current_user();
$tidakJumpa = function () { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Surat tidak dijumpai.'); };
$hantar = function ($bytes, $name, $muat) {
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('Content-Disposition: ' . ($muat ? 'attachment' : 'inline') . '; filename="' . $name . '"');
    echo $bytes; exit;
};
if (!surat_ready()) $tidakJumpa();

/* ---------- Pratonton (Admin sahaja) ---------- */
if (isset($_GET['pratonton'])) {
    if ($me['role'] !== 'admin') $tidakJumpa();
    $jenis = isset(SURAT_JENIS[$_GET['jenis'] ?? '']) ? $_GET['jenis'] : 'kelulusan';
    $a = permohonan_butiran_admin((int)$_GET['pratonton']);
    if (!$a || $a['status'] !== 'approved') $tidakJumpa();
    if (!surat_pdf_ready()) { http_response_code(503); header('Content-Type: text/plain; charset=utf-8'); exit('Library PDF (dompdf) belum dipasang.'); }
    $snap = surat_snapshot($a, $jenis, '[NO. SURAT — DIJANA SEMASA SURAT DIKELUARKAN]', date('Y-m-d H:i:s'));
    $hantar(surat_pdf($snap, 'PRATONTON'), 'Pratonton-' . preg_replace('/[^A-Za-z0-9\-]/', '', $a['ref_no']) . '.pdf', false);
}

/* ---------- Surat yang telah dijana ---------- */
$l = db_row('SELECT l.*, a.user_id, a.ref_no FROM application_letters l JOIN applications a ON a.id = l.application_id WHERE l.id = ?',
            [(int)($_GET['id'] ?? 0)]);
if (!$l) $tidakJumpa();
if ($me['role'] === 'pemilik' && ((int)$l['user_id'] !== (int)$me['uid'] || $l['status'] !== 'issued')) $tidakJumpa();

$path = surat_fail_sah($l);
if (!$path) {
    audit_log('letter.integrity_fail', 'application_letters', (int)$l['id'], null, ['letter_no' => $l['letter_no']]);
    http_response_code(410); header('Content-Type: text/plain; charset=utf-8');
    exit('Fail surat tidak dapat disahkan. Sila hubungi pihak MBAS.');
}
$muat = !empty($_GET['muat']);
audit_log('letter.download', 'application_letters', (int)$l['id'], null,
          ['letter_no' => $l['letter_no'], 'application_id' => (int)$l['application_id'], 'mode' => $muat ? 'download' : 'view']);
$hantar(file_get_contents($path), surat_nama_fail($l, $l['ref_no']), $muat);
