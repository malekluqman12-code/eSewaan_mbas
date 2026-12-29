<?php
/**
 * Permohonan sewaan Rumah Kedai MBAS (jadual `applications`).
 * Lihat database/migrasi_applications.sql untuk struktur jadual dan maksud setiap status.
 */

/** Kod status → label BM (dipaparkan kepada pemohon & staf). */
const PERMOHONAN_STATUS = [
    'submitted'    => 'Menunggu Semakan',
    'accepted'     => 'Diterima untuk Proses',
    'rejected'     => 'Ditolak',
    'interview'    => 'Menunggu Temu Duga',
    'approved'     => 'Lulus',
    'not_approved' => 'Tidak Lulus',
];
/** Label EN status (diasingkan kerana 'Lulus' dalam kamus umum bermaksud butang "Approve"). */
const PERMOHONAN_STATUS_EN = [
    'submitted' => 'Pending Review', 'accepted' => 'Accepted for Processing', 'rejected' => 'Rejected',
    'interview' => 'Awaiting Interview', 'approved' => 'Approved', 'not_approved' => 'Not Approved',
];
/** Warna lencana bagi setiap status. */
const PERMOHONAN_WARNA = [
    'submitted' => 'warning', 'accepted' => 'info', 'rejected' => 'danger',
    'interview' => 'warning', 'approved' => 'success', 'not_approved' => 'danger',
];

/** Lencana status permohonan (ikut bahasa semasa). */
function permohonan_badge($code)
{
    $label = current_lang() === 'en' ? (PERMOHONAN_STATUS_EN[$code] ?? $code) : (PERMOHONAN_STATUS[$code] ?? $code);
    return '<span class="badge-status badge-' . (PERMOHONAN_WARNA[$code] ?? 'neutral') . '">' . e($label) . '</span>';
}

/** Status yang masih dalam proses (belum ada keputusan akhir). */
const PERMOHONAN_DALAM_PROSES = ['submitted', 'accepted', 'interview'];
/** Status keputusan tidak berjaya. */
const PERMOHONAN_TIDAK_LULUS = ['rejected', 'not_approved'];

/** Adakah jadual `applications` wujud dalam pangkalan data semasa? (migrasi mungkin belum dijalankan) */
function permohonan_ready()
{
    static $ok = null;
    if ($ok === null) $ok = (bool)db_value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications'");
    return $ok;
}

/** Ringkasan bilangan permohonan seorang pemohon. */
function permohonan_ringkasan($uid)
{
    $z = ['jumlah' => 0, 'proses' => 0, 'lulus' => 0, 'tidak_lulus' => 0];
    if (!permohonan_ready()) return $z;
    $in = fn($a) => "'" . implode("','", $a) . "'";   // pemalar dalaman sahaja (bukan input pengguna)
    $r = db_row("SELECT COUNT(*) AS jumlah,
                        SUM(status IN (" . $in(PERMOHONAN_DALAM_PROSES) . ")) AS proses,
                        SUM(status = 'approved') AS lulus,
                        SUM(status IN (" . $in(PERMOHONAN_TIDAK_LULUS) . ")) AS tidak_lulus
                   FROM applications WHERE user_id = ?", [(int)$uid]);
    return array_map('intval', array_merge($z, array_filter((array)$r, fn($v) => $v !== null)));
}

/** Permohonan terkini seorang pemohon (dengan lokasi & lot yang dipohon). */
function permohonan_terkini($uid, $limit = 5)
{
    if (!permohonan_ready()) return [];
    return db_run("SELECT a.id, a.ref_no, a.status, a.created_at, p.code AS premise_code, p.lot_no, l.name AS location
                     FROM applications a
                LEFT JOIN premises p ON p.id = a.premise_id
                LEFT JOIN locations l ON l.id = p.location_id
                    WHERE a.user_id = ?
                 ORDER BY a.created_at DESC, a.id DESC
                    LIMIT " . max(1, (int)$limit), [(int)$uid])->fetchAll();
}

/* ---------------------------------------------------------------------------
 * Dokumen sokongan (jadual `application_documents`, lihat database/migrasi_dokumen_permohonan.sql)
 * ------------------------------------------------------------------------- */
/** Jenis dokumen yang diperlukan → label BM. Semua wajib. */
const PERMOHONAN_DOKUMEN = [
    'ic'   => 'Salinan Kad Pengenalan',
    'ssm'  => 'Dokumen Pendaftaran Perniagaan (SSM)',
    'bank' => 'Penyata Bank 3 Bulan Terkini',
];
const PERMOHONAN_DOKUMEN_MAX = 5 * 1024 * 1024;   // 5MB setiap fail
const PERMOHONAN_DOKUMEN_MIME = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

/** Adakah struktur dokumen & medan tujuan sewaan tersedia? */
function permohonan_dokumen_ready()
{
    static $ok = null;
    if ($ok === null) {
        $ok = permohonan_ready()
           && (bool)db_value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'application_documents'")
           && (bool)db_value("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = 'purpose'");
    }
    return $ok;
}

/**
 * Semak satu fail muat naik. Pulangkan [ext, mime, null] jika sah, atau [null, null, mesej ralat].
 * Jenis fail ditentukan oleh kandungan sebenar (finfo), bukan nama atau jenis yang dihantar pelayar.
 */
function permohonan_semak_fail($f)
{
    if (!$f || !isset($f['error']) || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return [null, null, 'Sila muat naik dokumen ini.'];
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) return [null, null, 'Saiz fail melebihi 5MB.'];
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return [null, null, 'Muat naik gagal. Sila cuba lagi.'];
    if ($f['size'] <= 0) return [null, null, 'Fail kosong. Sila pilih fail lain.'];
    if ($f['size'] > PERMOHONAN_DOKUMEN_MAX) return [null, null, 'Saiz fail melebihi 5MB.'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = PERMOHONAN_DOKUMEN_MIME[$mime] ?? null;
    if (!$ext) return [null, null, 'Format fail tidak dibenarkan. Hanya PDF, JPG atau PNG.'];
    return [$ext, $mime, null];
}

/** No. rujukan seterusnya: PM-TAHUN-NNNNN. Panggil di dalam transaksi + kunci 'permohonan_baharu'. */
function permohonan_ref_baharu()
{
    $prefix = 'PM-' . date('Y') . '-';
    $last = db_value("SELECT MAX(CAST(SUBSTRING(ref_no, ?) AS UNSIGNED)) FROM applications WHERE ref_no LIKE ? AND ref_no REGEXP '^PM-[0-9]{4}-[0-9]{5}$'",
                     [strlen($prefix) + 1, $prefix . '%']);
    return $prefix . str_pad((string)((int)$last + 1), 5, '0', STR_PAD_LEFT);
}

/** Satu permohonan milik pemohon (null jika bukan miliknya / tidak wujud). */
function permohonan_milik($id, $uid)
{
    if (!permohonan_ready()) return null;
    $purpose = permohonan_dokumen_ready() ? 'a.purpose' : 'NULL AS purpose';
    return db_row("SELECT a.id, a.ref_no, a.status, a.status_note, a.interview_at, a.decided_at, a.created_at, a.updated_at,
                          a.business_name, a.business_type, $purpose,
                          p.id AS premise_id, p.code AS premise_code, p.lot_no, p.size_desc, l.name AS location, l.address
                     FROM applications a
                LEFT JOIN premises p ON p.id = a.premise_id
                LEFT JOIN locations l ON l.id = p.location_id
                    WHERE a.id = ? AND a.user_id = ?", [(int)$id, (int)$uid]);
}

/** Senarai dokumen bagi satu permohonan. */
function permohonan_dokumen($appId)
{
    if (!permohonan_dokumen_ready()) return [];
    return db_run('SELECT id, doc_type, original_name, mime_type, file_size, uploaded_at FROM application_documents
                    WHERE application_id = ? ORDER BY FIELD(doc_type, \'ic\', \'ssm\', \'bank\')', [(int)$appId])->fetchAll();
}

/** Saiz fail mesra pengguna. */
function permohonan_saiz($b)
{
    return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
}

/* ---------------------------------------------------------------------------
 * SEMAKAN PERMOHONAN (Admin MBAS) — lihat permohonan.php
 * ------------------------------------------------------------------------- */
/** Tab senarai admin → [label, syarat SQL tetap (a = applications)]. Tiada input pengguna dalam syarat. */
const PERMOHONAN_TABS = [
    'semua'   => ['Semua', '1=1'],
    'baharu'  => ['Menunggu Semakan', "a.status = 'submitted'"],
    'proses'  => ['Dalam Proses', "a.status IN ('accepted', 'interview')"],
    'lulus'   => ['Lulus', "a.status = 'approved'"],
    'gagal'   => ['Tidak Berjaya', "a.status IN ('rejected', 'not_approved')"],
];

/**
 * Tindakan admin yang dibenarkan mengikut status semasa (aliran kerja):
 *   submitted → accepted | rejected
 *   accepted  → interview | approved | not_approved | rejected
 *   interview → interview (tukar tarikh) | approved | not_approved
 *   approved / not_approved / rejected = keputusan akhir (tiada tindakan)
 * nota: 'wajib' = catatan untuk pemohon mesti diisi.
 */
const PERMOHONAN_TINDAKAN = [
    'accept'      => ['dari' => ['submitted'],                          'ke' => 'accepted',     'label' => 'Terima untuk Proses', 'nota' => 'pilihan'],
    'interview'   => ['dari' => ['accepted', 'interview'],              'ke' => 'interview',    'label' => 'Tetapkan Temu Duga',  'nota' => 'pilihan'],
    'approve'     => ['dari' => ['accepted', 'interview'],              'ke' => 'approved',     'label' => 'Lulus',               'nota' => 'pilihan'],
    'not_approve' => ['dari' => ['accepted', 'interview'],              'ke' => 'not_approved', 'label' => 'Tidak Lulus',         'nota' => 'wajib'],
    'reject'      => ['dari' => ['submitted', 'accepted'],              'ke' => 'rejected',     'label' => 'Tolak Permohonan',    'nota' => 'wajib'],
];
/** Status keputusan (decided_by / decided_at direkodkan). */
const PERMOHONAN_KEPUTUSAN = ['approved', 'not_approved', 'rejected'];

/** Tindakan yang dibenarkan bagi satu status. */
function permohonan_tindakan_untuk($status)
{
    return array_filter(PERMOHONAN_TINDAKAN, fn($t) => in_array($status, $t['dari'], true));
}

/** Label status (ikut bahasa semasa) — untuk teks biasa. */
function permohonan_label($code)
{
    return current_lang() === 'en' ? (PERMOHONAN_STATUS_EN[$code] ?? $code) : (PERMOHONAN_STATUS[$code] ?? $code);
}

/** Butiran penuh satu permohonan untuk admin (pemohon, lot, perniagaan). */
function permohonan_butiran_admin($id)
{
    if (!permohonan_ready()) return null;
    $purpose = permohonan_dokumen_ready() ? 'a.purpose' : 'NULL AS purpose';
    $arkib = permohonan_arkib_ready();
    $abCol = $arkib ? 'ab.name AS archived_by_name' : '0 AS is_archived, NULL AS archived_at, NULL AS archived_by, NULL AS archived_by_name';
    $abJoin = $arkib ? 'LEFT JOIN users ab ON ab.id = a.archived_by' : '';
    return db_row("SELECT a.*, $purpose, $abCol, u.name AS user_name, u.email, u.phone AS user_phone, u.status AS user_status,
                          o.full_name, o.ic_no, o.phone AS owner_phone, o.address AS owner_address,
                          p.id AS premise_id, p.code AS premise_code, p.lot_no, p.size_desc, p.status AS premise_status,
                          l.name AS location, l.address, du.name AS decided_by_name
                     FROM applications a
                     JOIN users u ON u.id = a.user_id
                LEFT JOIN owners o ON o.user_id = a.user_id
                LEFT JOIN premises p ON p.id = a.premise_id
                LEFT JOIN locations l ON l.id = p.location_id
                LEFT JOIN users du ON du.id = a.decided_by
                $abJoin
                    WHERE a.id = ?", [(int)$id]);
}

/**
 * Halangan untuk meluluskan: lot sudah ada permohonan lain yang Lulus, sewaan aktif semasa,
 * atau premis tidak tersedia (disewa / penyelenggaraan / tidak aktif). Pulangkan mesej atau null.
 */
function permohonan_halangan_lulus(array $a)
{
    if (!$a['premise_id']) return 'Lot bagi permohonan ini tidak lagi wujud.';
    // Skop sistem: Rumah Kedai sahaja. Lot di lokasi lain (bukan Rumah Kedai / lokasi tidak aktif) tidak boleh diluluskan.
    require_once __DIR__ . '/rumah_kedai.php';
    if (rk_ready() && !db_value("SELECT COUNT(*) FROM premises p JOIN locations l ON l.id = p.location_id
                                  WHERE p.id = ? AND l.is_rumah_kedai = 1 AND l.status = 'active'", [$a['premise_id']])) {
        return 'Lot ini bukan dalam skop Rumah Kedai MBAS. Permohonan ini tidak boleh diluluskan.';
    }
    if (in_array($a['premise_status'], ['rented', 'maintenance', 'inactive'], true)) return 'Lot ini tidak tersedia (disewa, dalam penyelenggaraan atau tidak aktif).';
    if (db_value("SELECT COUNT(*) FROM applications WHERE premise_id = ? AND status = 'approved' AND id <> ?", [$a['premise_id'], $a['id']])) {
        return 'Lot ini sudah mempunyai permohonan lain yang diluluskan.';
    }
    require_once __DIR__ . '/premis_status.php';
    if (premis_active_now($a['premise_id'])) {
        return 'Lot ini sedang disewa (terdapat sewaan aktif).';
    }
    return null;
}

/** Sejarah permohonan daripada audit log (dihantar & setiap perubahan status). */
function permohonan_sejarah($id)
{
    $rows = db_run("SELECT al.action, al.new_values, al.created_at, u.name AS user_name
                      FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
                     WHERE al.table_name = 'applications' AND al.record_id = ? AND al.action IN ('application.create', 'application.status', 'application.archive', 'application.restore')
                  ORDER BY al.created_at, al.id", [(int)$id])->fetchAll();
    foreach ($rows as &$r) $r['new'] = json_decode((string)$r['new_values'], true) ?: [];
    return $rows;
}

/** ID Admin MBAS aktif yang boleh menyemak permohonan (modul `sewaan`). Super Admin tidak termasuk. */
function permohonan_admin_ids()
{
    return array_map('intval', db_run("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
        WHERE u.status = 'active' AND r.code = 'admin' AND EXISTS (
              SELECT 1 FROM user_permissions up JOIN modules m ON m.id = up.module_id WHERE up.user_id = u.id AND m.code = 'sewaan')")->fetchAll(PDO::FETCH_COLUMN));
}

/* --------------------------------------------------------------------------
 * ARKIB PERMOHONAN (Admin MBAS)
 * Hanya permohonan Ditolak / Tidak Lulus boleh diarkibkan. Rekod TIDAK dipadam
 * dan status TIDAK diubah — hanya ditanda is_archived = 1 (database/migrasi_arkib.sql).
 * Status lot Rumah Kedai tidak terjejas kerana ia dikira daripada status permohonan sahaja.
 * ------------------------------------------------------------------------ */
const PERMOHONAN_BOLEH_ARKIB = ['rejected', 'not_approved'];

function permohonan_arkib_ready()
{
    static $ok = null;
    if ($ok === null) $ok = permohonan_ready() && (bool)db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND COLUMN_NAME = 'is_archived'");
    return $ok;
}

/** Syarat SQL senarai Semakan Permohonan (sembunyikan yang diarkibkan). */
function permohonan_sql_aktif($alias = 'a')
{
    return permohonan_arkib_ready() ? "$alias.is_archived = 0" : '1=1';
}

/**
 * Arkib ($arkib = true) atau pulihkan ($arkib = false) satu permohonan.
 * Kemas kini bersyarat (status & keadaan arkib disemak dalam WHERE) + audit dalam satu transaksi.
 * updated_at dikekalkan supaya rekod asal tidak berubah selain medan arkib.
 */
function permohonan_tukar_arkib($id, $uid, $arkib)
{
    if (!permohonan_arkib_ready()) throw new DomainException('Fungsi Permohonan Disimpan belum tersedia dalam pangkalan data ini (migrasi belum dijalankan).');
    $a = permohonan_butiran_admin($id);
    if (!$a) throw new DomainException('Permohonan tidak dijumpai.');
    if (!in_array($a['status'], PERMOHONAN_BOLEH_ARKIB, true))
        throw new DomainException('Hanya permohonan berstatus Ditolak atau Tidak Lulus boleh disimpan.');
    if ((int)$a['is_archived'] === ($arkib ? 1 : 0))
        throw new DomainException($arkib ? 'Permohonan ini telah pun disimpan.' : 'Permohonan ini tiada dalam senarai Permohonan Disimpan.');

    $in = "'" . implode("', '", PERMOHONAN_BOLEH_ARKIB) . "'";
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $n = $arkib
            ? db_run("UPDATE applications SET is_archived = 1, archived_at = NOW(), archived_by = ?, updated_at = updated_at
                       WHERE id = ? AND is_archived = 0 AND status IN ($in)", [(int)$uid, (int)$id])->rowCount()
            : db_run("UPDATE applications SET is_archived = 0, archived_at = NULL, archived_by = NULL, updated_at = updated_at
                       WHERE id = ? AND is_archived = 1 AND status IN ($in)", [(int)$id])->rowCount();
        if ($n !== 1) throw new DomainException('Permohonan telah diubah oleh pengguna lain. Sila semak semula.');
        audit_log($arkib ? 'application.archive' : 'application.restore', 'applications', (int)$id,
            ['is_archived' => (int)$a['is_archived'], 'archived_at' => $a['archived_at'], 'archived_by' => $a['archived_by']],
            ['ref_no' => $a['ref_no'], 'status' => $a['status'], 'is_archived' => $arkib ? 1 : 0]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    return $a;
}
