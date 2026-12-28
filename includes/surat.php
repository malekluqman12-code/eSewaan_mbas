<?php
/**
 * Surat Kelulusan / Surat Tawaran — permohonan sewaan Rumah Kedai yang berstatus Lulus.
 *
 * Peraturan:
 *  - Hanya Admin MBAS menjana & membatalkan surat (disemak oleh pemanggil: permohonan.php).
 *  - Surat hanya untuk permohonan berstatus 'approved' (disemak semula di dalam transaksi).
 *  - Hanya SATU surat aktif (status 'issued') bagi setiap permohonan.
 *  - Surat tidak dipadam: dibatalkan dengan sebab; surat baharu menggunakan nombor baharu.
 *  - PDF disimpan dalam uploads/surat/<id permohonan>/<nama rawak>.pdf (akses web terus disekat)
 *    dan dihantar melalui surat.php selepas semakan kebenaran & integriti (SHA-256).
 * Lihat database/migrasi_surat.sql.
 */
require_once __DIR__ . '/permohonan.php';
require_once __DIR__ . '/surat_templat.php';

/** Format sementara no. surat (menunggu format rasmi MBAS): <awalan>-<tahun>-<5 digit>. */
const SURAT_NO_AWALAN = ['kelulusan' => 'SK-RK', 'tawaran' => 'ST-RK'];
const SURAT_DIR = 'uploads/surat';

/** Jadual application_letters wujud? */
function surat_ready()
{
    static $ok = null;
    if ($ok === null) $ok = permohonan_ready() && (bool)db_value("SELECT COUNT(*) FROM information_schema.TABLES
                                                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_letters'");
    return $ok;
}

/** Library dompdf dipasang (composer install)? */
function surat_pdf_ready()
{
    static $ok = null;
    if ($ok === null) {
        $auto = BASE_PATH . '/vendor/autoload.php';
        $ok = is_file($auto) && (require_once $auto) && class_exists('Dompdf\\Dompdf');
    }
    return $ok;
}

/** Surat aktif bagi satu permohonan (atau null). */
function surat_aktif($appId)
{
    if (!surat_ready()) return null;
    return db_row("SELECT * FROM application_letters WHERE application_id = ? AND status = 'issued' ORDER BY id DESC LIMIT 1", [(int)$appId]);
}

/** Sejarah semua surat (aktif & dibatalkan) bagi satu permohonan. */
function surat_sejarah($appId)
{
    if (!surat_ready()) return [];
    return db_run("SELECT l.*, ib.name AS issued_by_name, cb.name AS cancelled_by_name
                     FROM application_letters l
                LEFT JOIN users ib ON ib.id = l.issued_by
                LEFT JOIN users cb ON cb.id = l.cancelled_by
                    WHERE l.application_id = ? ORDER BY l.id DESC", [(int)$appId])->fetchAll();
}

/** Data surat (snapshot) daripada butiran permohonan admin. */
function surat_snapshot(array $a, $jenis, $letterNo, $tarikh)
{
    return [
        'jenis'            => $jenis,
        'letter_no'        => $letterNo,
        'tarikh_surat'     => $tarikh,
        'ref_no'           => $a['ref_no'],
        'nama'             => $a['full_name'] ?: $a['user_name'],
        'ic_no'            => $a['ic_no'],
        'alamat'           => $a['owner_address'],
        'business_name'    => $a['business_name'],
        'business_type'    => $a['business_type'],
        'lokasi'           => $a['location'],
        'alamat_lokasi'    => $a['address'],
        'lot_no'           => $a['lot_no'],
        'premise_code'     => $a['premise_code'],
        'tarikh_keputusan' => $a['decided_at'],
        'templat'          => SURAT_TEMPLAT_VER,
    ];
}

/** Jana bait PDF daripada snapshot. */
function surat_pdf(array $snapshot, $tanda = '')
{
    if (!surat_pdf_ready()) throw new RuntimeException('dompdf tidak dipasang');
    $opt = new Dompdf\Options();
    $opt->set('isRemoteEnabled', false);          // tiada sumber jauh (logo dibenam sebagai data URI)
    $opt->set('isJavascriptEnabled', false);
    $opt->set('isPhpEnabled', false);
    $opt->set('defaultFont', 'DejaVu Sans');
    $opt->setChroot([BASE_PATH]);
    $pdf = new Dompdf\Dompdf($opt);
    $pdf->loadHtml(surat_html($snapshot, $tanda), 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    $c = $pdf->getCanvas();
    $c->page_text($c->get_width() - 95, $c->get_height() - 30, 'Halaman {PAGE_NUM}/{PAGE_COUNT}', null, 7, [0.42, 0.45, 0.5]);
    return $pdf->output();
}

/** Surat boleh dijana? Pulangkan mesej halangan atau null. */
function surat_halangan(array $a)
{
    if (!surat_ready()) return 'Modul surat belum tersedia dalam pangkalan data ini (migrasi belum dijalankan).';
    if (!surat_pdf_ready()) return 'Library PDF (dompdf) belum dipasang pada pelayan.';
    if ($a['status'] !== 'approved') return 'Surat hanya boleh dijana bagi permohonan yang telah Lulus.';
    if (surat_aktif($a['id'])) return 'Permohonan ini sudah mempunyai surat aktif. Batalkan surat tersebut terlebih dahulu untuk menjana surat baharu.';
    return null;
}

/** No. surat seterusnya (dipanggil di dalam kunci GET_LOCK). */
function surat_no_baharu($jenis)
{
    $prefix = SURAT_NO_AWALAN[$jenis] . '-' . date('Y') . '-';
    $last = db_value('SELECT MAX(CAST(SUBSTRING(letter_no, ?) AS UNSIGNED)) FROM application_letters WHERE letter_no LIKE ?',
                     [strlen($prefix) + 1, addcslashes($prefix, '%_\\') . '%']);
    return $prefix . str_pad((string)((int)$last + 1), 5, '0', STR_PAD_LEFT);
}

/**
 * Jana & simpan surat. Pulangkan baris surat baharu.
 * Melontar DomainException (mesej untuk pengguna) jika tidak dibenarkan.
 */
function surat_jana($appId, $jenis, $adminUid)
{
    if (!isset(SURAT_JENIS[$jenis])) throw new DomainException('Jenis surat tidak sah.');
    $pdo = db();
    $locked = (int)db_value("SELECT GET_LOCK('esewaan_surat_jana', 10)") === 1;
    if (!$locked) throw new DomainException('Sistem sedang sibuk. Sila cuba lagi.');
    $fullPath = null; $written = false;
    try {
        $pdo->beginTransaction();
        // Kunci baris permohonan & semak semula status di dalam transaksi
        $st = db_value('SELECT status FROM applications WHERE id = ? FOR UPDATE', [(int)$appId]);
        $a = $st !== null ? permohonan_butiran_admin($appId) : null;
        if (!$a) throw new DomainException('Permohonan tidak dijumpai.');
        if ($h = surat_halangan($a)) throw new DomainException($h);

        $no = surat_no_baharu($jenis);
        $now = date('Y-m-d H:i:s');
        $snap = surat_snapshot($a, $jenis, $no, $now);
        $bytes = surat_pdf($snap);

        $dir = SURAT_DIR . '/' . (int)$appId;
        if (!is_dir(BASE_PATH . '/' . $dir) && !mkdir(BASE_PATH . '/' . $dir, 0750, true)) throw new RuntimeException('mkdir gagal');
        $rel = $dir . '/' . bin2hex(random_bytes(16)) . '.pdf';
        $fullPath = BASE_PATH . '/' . $rel;
        if (file_put_contents($fullPath, $bytes, LOCK_EX) !== strlen($bytes)) throw new RuntimeException('simpan PDF gagal');
        $written = true;

        db_run('INSERT INTO application_letters (application_id, letter_no, letter_type, snapshot, template_ver, file_path, file_sha256, status, issued_by, issued_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, \'issued\', ?, ?)',
               [(int)$appId, $no, $jenis, json_encode($snap, JSON_UNESCAPED_UNICODE), SURAT_TEMPLAT_VER, $rel, hash('sha256', $bytes), (int)$adminUid, $now]);
        $lid = (int)$pdo->lastInsertId();
        audit_log('letter.issue', 'application_letters', $lid, null,
                  ['application_id' => (int)$appId, 'ref_no' => $a['ref_no'], 'letter_no' => $no, 'letter_type' => $jenis], (int)$adminUid);

        require_once __DIR__ . '/notif.php';
        if (notif_auto_enabled()) {
            notif_send([(int)$a['user_id']], 'application_letter', SURAT_JENIS[$jenis] . ' dikeluarkan',
                       SURAT_JENIS[$jenis] . " ($no) bagi permohonan {$a['ref_no']} telah dikeluarkan. Sila muat turun surat dan bawa ke kaunter MBAS.",
                       'permohonan-saya.php?id=' . (int)$appId);
        }
        $pdo->commit();
        return db_row('SELECT * FROM application_letters WHERE id = ?', [$lid]);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // Fail yang baru ditulis oleh panggilan INI sahaja (tiada rekod) ditanda tidak sah dengan menukar nama
        if ($written && $fullPath && is_file($fullPath)) @rename($fullPath, $fullPath . '.gagal');
        throw $ex;
    } finally {
        db_value("SELECT RELEASE_LOCK('esewaan_surat_jana')");
    }
}

/** Batalkan surat aktif (sebab wajib). Rekod & fail dikekalkan. */
function surat_batal($letterId, $appId, $sebab, $adminUid)
{
    $sebab = trim((string)$sebab);
    if ($sebab === '') throw new DomainException('Sila nyatakan sebab pembatalan surat.');
    if (mb_strlen($sebab) > 255) throw new DomainException('Sebab pembatalan terlalu panjang (maksimum 255 aksara).');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $l = db_row("SELECT * FROM application_letters WHERE id = ? AND application_id = ? FOR UPDATE", [(int)$letterId, (int)$appId]);
        if (!$l) throw new DomainException('Surat tidak dijumpai.');
        if ($l['status'] !== 'issued') throw new DomainException('Surat ini telah dibatalkan sebelum ini.');
        $n = db_run("UPDATE application_letters SET status = 'cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ?
                      WHERE id = ? AND status = 'issued'", [(int)$adminUid, $sebab, (int)$letterId])->rowCount();
        if ($n !== 1) throw new DomainException('Surat ini telah dikemas kini oleh pengguna lain. Sila semak semula.');
        audit_log('letter.cancel', 'application_letters', (int)$letterId, ['status' => 'issued'],
                  ['status' => 'cancelled', 'letter_no' => $l['letter_no'], 'application_id' => (int)$appId, 'cancel_reason' => $sebab], (int)$adminUid);
        $pdo->commit();
        return $l;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}

/** Laluan penuh fail surat yang sah (di dalam uploads/surat/) & integriti betul, atau null. */
function surat_fail_sah(array $l)
{
    $base = realpath(BASE_PATH . '/' . SURAT_DIR);
    $path = realpath(BASE_PATH . '/' . $l['file_path']);
    if (!$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) return null;
    if (!hash_equals((string)$l['file_sha256'], hash_file('sha256', $path))) return null;
    return $path;
}

/** Nama fail muat turun yang selamat, cth. Surat-Kelulusan-PM-2026-00004-SK-RK-2026-00001.pdf */
function surat_nama_fail(array $l, $refNo)
{
    $s = fn($v) => preg_replace('/[^A-Za-z0-9\-]/', '', (string)$v);
    return 'Surat-' . ucfirst($s($l['letter_type'])) . '-' . $s($refNo) . '-' . $s($l['letter_no']) . '.pdf';
}
