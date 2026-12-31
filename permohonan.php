<?php
/**
 * Semakan Permohonan (Admin MBAS) — permohonan sewaan Rumah Kedai.
 *  - Senarai: tab status, carian (no. rujukan / pemohon / No. KP / perniagaan / lot), penapis lokasi, pagination
 *  - ?id=ID : butiran permohonan, maklumat pemohon, dokumen sokongan, sejarah status
 *  - POST aksi (CSRF): accept | interview | approve | not_approve | reject — mengikut aliran kerja
 *    dalam PERMOHONAN_TINDAKAN (includes/permohonan.php). Kemas kini bersyarat pada status semasa
 *    (elak dua admin mengubah serentak), audit log, dan notifikasi kepada pemohon.
 *  - POST aksi surat_jana | surat_batal (CSRF): Surat Kelulusan / Tawaran bagi permohonan Lulus (includes/surat.php)
 *  - POST aksi arkib | pulihkan (CSRF): Arkib Permohonan bagi status Ditolak / Tidak Lulus sahaja (status tidak diubah)
 *  - Permohonan yang diarkibkan tidak dipaparkan dalam senarai ini (lihat arkib-permohonan.php)
 * Akses: Admin MBAS dengan modul `sewaan` sahaja (Super Admin tidak digunakan untuk modul ini).
 * Tiada bayaran dalam talian; bayaran dibuat di kaunter MBAS selepas Lulus.
 */
$PAGE = 'permohonan'; $TITLE = 'Semakan Permohonan'; $ALLOW = ['admin'];
$PAGE_CSS = ['assets/css/permohonan.css?v=11'];   // gaya khusus senarai Semakan Permohonan sahaja
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW, 'sewaan');
require_once __DIR__ . '/includes/permohonan.php';
require_once __DIR__ . '/includes/rumah_kedai.php';

$me = current_user();
$siap = permohonan_ready();

/* ======================= TINDAKAN STATUS (POST) ======================= */
$errors = []; $postAksi = ''; $postForm = ['nota' => '', 'interview_at' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $back = 'permohonan.php?id=' . $id;
    $a = $siap ? permohonan_butiran_admin($id) : null;
    if (!$a) { set_flash(e(t('Permohonan tidak dijumpai.')), false); header('Location: permohonan.php'); exit; }

    /* ---- Surat Kelulusan / Tawaran (Admin sahaja; permohonan Lulus sahaja — disemak semula dalam surat_jana) ---- */
    if (in_array($_POST['aksi'] ?? '', ['surat_jana', 'surat_batal'], true)) {
        require_once __DIR__ . '/includes/surat.php';
        try {
            if ($_POST['aksi'] === 'surat_jana') {
                $l = surat_jana($id, (string)($_POST['jenis'] ?? ''), $me['uid']);
                set_flash(sprintf(e(t('%s %s telah dijana.')), e(t(SURAT_JENIS[$l['letter_type']])), '<b class="mono">' . e($l['letter_no']) . '</b>'));
            } else {
                $l = surat_batal((int)($_POST['letter_id'] ?? 0), $id, $_POST['sebab'] ?? '', $me['uid']);
                set_flash(sprintf(e(t('Surat %s telah dibatalkan. Rekod surat dikekalkan dalam sejarah.')), '<b class="mono">' . e($l['letter_no']) . '</b>'));
            }
        } catch (DomainException $ex) {
            set_flash(e(t($ex->getMessage())), false);
        } catch (Throwable $ex) {
            error_log('surat: ' . $ex->getMessage());
            set_flash(e(t('Surat tidak dapat diproses. Sila cuba lagi.')), false);
        }
        header("Location: $back#surat"); exit;
    }

    /* ---- Arkib / Pulihkan (Ditolak / Tidak Lulus sahaja; rekod & status tidak diubah) ---- */
    if (in_array($_POST['aksi'] ?? '', ['arkib', 'pulihkan'], true)) {
        $arkib = $_POST['aksi'] === 'arkib';
        try {
            permohonan_tukar_arkib($id, $me['uid'], $arkib);
            set_flash(sprintf(e(t($arkib
                ? 'Permohonan %s telah disimpan. Rekod dan dokumen dikekalkan dan boleh dilihat dalam Permohonan Disimpan.'
                : 'Permohonan %s telah dikembalikan ke senarai Semakan Permohonan. Status asal dikekalkan.')), '<b class="mono">' . e($a['ref_no']) . '</b>'));
        } catch (DomainException $ex) {
            set_flash(e(t($ex->getMessage())), false);
        } catch (Throwable $ex) {
            error_log('arkib: ' . $ex->getMessage());
            set_flash(e(t('Permohonan tidak dapat diproses. Sila cuba lagi.')), false);
        }
        $dari = (string)($_POST['dari'] ?? '');
        header('Location: ' . ($dari === 'arkib' ? 'arkib-permohonan.php' : $back)); exit;
    }

    $postAksi = (string)($_POST['aksi'] ?? '');
    $t = PERMOHONAN_TINDAKAN[$postAksi] ?? null;
    // Status berubah sejak halaman dibuka (cth. admin lain telah bertindak)
    if (!$t || ($_POST['status_semasa'] ?? '') !== $a['status'] || !in_array($a['status'], $t['dari'], true)) {
        set_flash(e(t('Tindakan tidak sah untuk status semasa permohonan ini. Sila semak semula.')), false);
        header("Location: $back"); exit;
    }

    $nota = trim(preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)($_POST['nota'] ?? '')));
    $postForm['nota'] = $nota;
    if ($t['nota'] === 'wajib' && $nota === '') $errors['nota'] = 'Sila nyatakan sebab / catatan untuk pemohon.';
    elseif (mb_strlen($nota) > 255) $errors['nota'] = 'Catatan terlalu panjang (maksimum 255 aksara).';

    $temuduga = null;
    if ($postAksi === 'interview') {
        $raw = (string)($_POST['interview_at'] ?? '');
        $postForm['interview_at'] = $raw;
        $dt = DateTime::createFromFormat('!Y-m-d\TH:i', $raw);
        if ($raw === '') $errors['interview_at'] = 'Sila pilih tarikh dan masa temu duga.';
        elseif (!$dt || $dt->format('Y-m-d\TH:i') !== $raw) $errors['interview_at'] = 'Tarikh dan masa temu duga tidak sah.';
        elseif ($dt <= new DateTime()) $errors['interview_at'] = 'Tarikh temu duga mesti selepas masa sekarang.';
        elseif ($dt > new DateTime('+1 year')) $errors['interview_at'] = 'Tarikh temu duga terlalu jauh (maksimum 1 tahun).';
        else $temuduga = $dt->format('Y-m-d H:i:s');
    }
    if ($postAksi === 'approve' && !$errors && ($h = permohonan_halangan_lulus($a))) $errors['_'] = $h;

    if (!$errors) {
        $ke = $t['ke'];
        $set = ['status = ?', 'status_note = ?']; $args = [$ke, $nota !== '' ? $nota : null];
        if ($temuduga) { $set[] = 'interview_at = ?'; $args[] = $temuduga; }
        if (in_array($ke, PERMOHONAN_KEPUTUSAN, true)) { $set[] = 'decided_by = ?'; $set[] = 'decided_at = NOW()'; $args[] = $me['uid']; }
        array_push($args, $id, $a['status']);
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $n = db_run('UPDATE applications SET ' . implode(', ', $set) . ' WHERE id = ? AND status = ?', $args)->rowCount();
            if ($n !== 1) throw new DomainException('berubah');
            audit_log('application.status', 'applications', $id,
                ['status' => $a['status'], 'status_note' => $a['status_note'], 'interview_at' => $a['interview_at']],
                array_filter(['ref_no' => $a['ref_no'], 'status' => $ke, 'status_note' => $nota !== '' ? $nota : null, 'interview_at' => $temuduga], fn($v) => $v !== null));

            // Maklumkan pemohon (jika penjanaan notifikasi dihidupkan — tetapan notif_auto)
            require_once __DIR__ . '/includes/notif.php';
            if (notif_auto_enabled()) {
                $msg = [
                    'accepted'     => "Permohonan {$a['ref_no']} telah diterima untuk diproses.",
                    'interview'    => "Anda dipanggil untuk temu duga bagi permohonan {$a['ref_no']} pada " . ($temuduga ? date('d/m/Y, h:i A', strtotime($temuduga)) : '') . '.',
                    'approved'     => "Tahniah! Permohonan {$a['ref_no']} telah diluluskan. Sila hadir ke kaunter MBAS untuk urusan selanjutnya.",
                    'not_approved' => "Permohonan {$a['ref_no']} tidak diluluskan.",
                    'rejected'     => "Permohonan {$a['ref_no']} ditolak semasa semakan.",
                ][$ke];
                notif_send([(int)$a['user_id']], 'application_' . $ke, 'Status permohonan: ' . PERMOHONAN_STATUS[$ke],
                           $msg . ($nota !== '' ? " Catatan: $nota" : ''), 'permohonan-saya.php?id=' . $id);
            }
            $pdo->commit();
            set_flash(sprintf(e(t('Status permohonan %s dikemas kini kepada: %s.')), '<b class="mono">' . e($a['ref_no']) . '</b>', '<b>' . e(permohonan_label($ke)) . '</b>'));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (!$ex instanceof DomainException) error_log('permohonan status: ' . $ex->getMessage());
            set_flash(e(t($ex instanceof DomainException
                ? 'Status permohonan telah diubah oleh pengguna lain. Sila semak semula.'
                : 'Status permohonan tidak dapat dikemas kini. Sila cuba lagi.')), false);
        }
        header("Location: $back"); exit;
    }
    $_GET['id'] = $id;   // paparkan semula butiran dengan ralat
}

/* ======================= DATA PAPARAN ======================= */
$detail = null;
if ($siap && isset($_GET['id'])) {
    $detail = permohonan_butiran_admin((int)$_GET['id']);
    if (!$detail) { set_flash(e(t('Permohonan tidak dijumpai.')), false); header('Location: permohonan.php'); exit; }
}

$tab = isset(PERMOHONAN_TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'semua';
$lokasi = rk_ready() ? rk_lokasi() : [];
$lokasiIds = array_map('intval', array_column($lokasi, 'id'));
$f = [
    'q'      => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
    'lokasi' => in_array((int)($_GET['lokasi'] ?? 0), $lokasiIds, true) ? (int)$_GET['lokasi'] : 0,
];
$perPage = 5;   // Fasa 5.3: 5 rekod setiap halaman (susun atur dua bahagian)
$page = max(1, (int)($_GET['page'] ?? 1));
// Medan alamat / keterangan lot (migrasi_lot_alamat.sql) — dibaca jika wujud sahaja
$adaDetail = $siap && (bool)db_value("SELECT COUNT(*) FROM information_schema.columns
                                       WHERE table_schema = DATABASE() AND table_name = 'premises' AND column_name = 'location_detail'");
$total = 0; $apps = []; $tabCounts = array_fill_keys(array_keys(PERMOHONAN_TABS), 0);
if ($siap && !$detail) {
    $from = 'FROM applications a JOIN users u ON u.id = a.user_id LEFT JOIN owners o ON o.user_id = a.user_id
             LEFT JOIN premises p ON p.id = a.premise_id LEFT JOIN locations l ON l.id = p.location_id';
    $w = [permohonan_sql_aktif()]; $args = [];
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $w[] = '(a.ref_no LIKE ? OR o.full_name LIKE ? OR u.name LIKE ? OR o.ic_no LIKE ? OR a.business_name LIKE ? OR p.lot_no LIKE ? OR p.code LIKE ? OR l.name LIKE ?'
             . ($adaDetail ? ' OR p.location_detail LIKE ?' : '') . ')';
        array_push($args, $like, $like, $like, $like, $like, $like, $like, $like);
        if ($adaDetail) $args[] = $like;
    }
    if ($f['lokasi']) { $w[] = 'p.location_id = ?'; $args[] = $f['lokasi']; }
    $where = implode(' AND ', $w);
    foreach (PERMOHONAN_TABS as $k => [, $cond]) $tabCounts[$k] = (int)db_value("SELECT COUNT(*) $from WHERE $where AND $cond", $args);
    $total = $tabCounts[$tab];
    $page = min($page, max(1, (int)ceil($total / $perPage)));
    $apps = db_run("SELECT a.id, a.ref_no, a.status, a.business_name, a.created_at, a.interview_at,
                           COALESCE(o.full_name, u.name) AS pemohon, o.ic_no, p.code AS premise_code, p.lot_no, l.name AS location,
                           " . ($adaDetail ? 'p.location_detail' : 'NULL') . " AS location_detail
                    $from WHERE $where AND " . PERMOHONAN_TABS[$tab][1] . "
                    ORDER BY FIELD(a.status, 'submitted', 'accepted', 'interview') = 0, a.created_at DESC, a.id DESC
                    LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $args)->fetchAll();
}
$ringkas = $siap ? db_row("SELECT COUNT(*) AS jumlah, SUM(status = 'submitted') AS baharu, SUM(status IN ('accepted', 'interview')) AS proses,
                                  SUM(status = 'approved') AS lulus, SUM(status IN ('rejected', 'not_approved')) AS gagal FROM applications a
                            WHERE " . permohonan_sql_aktif()) : null;
$bilArkib = permohonan_arkib_ready() ? (int)db_value('SELECT COUNT(*) FROM applications WHERE is_archived = 1') : 0;

require __DIR__ . '/includes/header.php';

$tarikh = fn($d, $jam = false) => $d ? date($jam ? 'd/m/Y, h:i A' : 'd/m/Y', strtotime($d)) : null;
function pa_info($label, $value, $cls = 'col-sm-6', $mono = false)
{
    return '<div class="' . $cls . '"><div class="cell-sub">' . e(t($label)) . '</div>'
         . '<div class="fw-semibold text-break' . ($mono ? ' mono' : '') . '" data-no-i18n>' . ($value !== null && $value !== '' ? e($value) : '<span class="text-muted">—</span>') . '</div></div>';
}

if (!$siap):
    page_header('Semakan Permohonan'); ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Modul permohonan belum tersedia dalam pangkalan data ini (migrasi belum dijalankan).')) ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; return; endif;

/* ======================= BUTIRAN PERMOHONAN ======================= */
if ($detail):
    $docs = permohonan_dokumen($detail['id']);
    $sejarah = permohonan_sejarah($detail['id']);
    $tindakan = permohonan_tindakan_untuk($detail['status']);
    $halangan = isset($tindakan['approve']) ? permohonan_halangan_lulus($detail) : null;
    if ($detail['status'] === 'approved') {
        require_once __DIR__ . '/includes/surat.php';
        $suratSiap = surat_ready();
        $suratAktif = $suratSiap ? surat_aktif($detail['id']) : null;
        $suratSejarah = $suratSiap ? surat_sejarah($detail['id']) : [];
        $suratHalangan = $suratSiap ? surat_halangan($detail) : null;
    }
    $diarkib = (int)$detail['is_archived'] === 1;
    $bolehArkib = permohonan_arkib_ready() && in_array($detail['status'], PERMOHONAN_BOLEH_ARKIB, true);
    page_header('Butiran Permohonan', $detail['ref_no'], $diarkib
        ? '<a href="arkib-permohonan.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-left"></i> ' . e(t('Kembali ke Permohonan Disimpan')) . '</a>'
        : '<a href="permohonan.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-left"></i> ' . e(t('Kembali ke Senarai')) . '</a>');
?>
<?php if ($diarkib): ?>
<div class="alert-mbas mb-4"><i class="bi bi-archive"></i><div><?= sprintf(e(t('Permohonan ini telah disimpan pada %s oleh %s. Ia tidak dipaparkan dalam senarai Semakan Permohonan.')),
    '<b>' . e($tarikh($detail['archived_at'], true)) . '</b>', '<b data-no-i18n>' . e($detail['archived_by_name'] ?? '—') . '</b>') ?></div></div>
<?php endif; ?>
<?php if (isset($errors['_'])): ?>
<div class="alert-mbas err mb-4"><i class="bi bi-x-circle-fill"></i><div><?= e(t($errors['_'])) ?></div></div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-8">
        <!-- Pemohon -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-person-vcard"></i> <?= e(t('Maklumat Pemohon')) ?></h2></div><?= permohonan_badge($detail['status']) ?></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <?= pa_info('Nama Penuh', $detail['full_name'] ?? $detail['user_name']) ?>
                    <?= pa_info('No. Kad Pengenalan', $detail['ic_no'], 'col-sm-6', true) ?>
                    <?= pa_info('No. Telefon', $detail['owner_phone'] ?: $detail['user_phone']) ?>
                    <?= pa_info('E-mel', $detail['email']) ?>
                    <?php if ($detail['owner_address'] !== null && trim($detail['owner_address']) !== ''): ?>
                    <?= pa_info('Alamat', $detail['owner_address'], 'col-12') ?>
                    <?php else: ?>
                    <div class="col-12"><div class="cell-sub"><?= e(t('Alamat')) ?></div><div class="text-muted fst-italic"><?= e(t('Belum diisi oleh pemohon')) ?></div></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Perniagaan -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-briefcase"></i> <?= e(t('Maklumat Perniagaan')) ?></h2></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <?= pa_info('Nama Perniagaan', $detail['business_name']) ?>
                    <?= pa_info('Jenis Perniagaan', $detail['business_type']) ?>
                    <div class="col-12"><div class="cell-sub"><?= e(t('Tujuan Sewaan')) ?></div>
                        <div class="text-break" style="white-space:pre-line" data-no-i18n><?= $detail['purpose'] !== null && $detail['purpose'] !== '' ? e($detail['purpose']) : '<span class="text-muted">—</span>' ?></div></div>
                </div>
            </div>
        </div>

        <!-- Dokumen -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-folder2-open"></i> <?= e(t('Dokumen Sokongan')) ?></h2><div class="sub"><?= e(t('Dokumen yang dihantar bersama permohonan')) ?></div></div></div>
            <?php if (!$docs): ?>
                <div class="card-body-mbas text-muted"><?= e(t('Tiada dokumen sokongan direkodkan bagi permohonan ini.')) ?></div>
            <?php else: foreach ($docs as $d): ?>
            <div class="list-row">
                <i class="bi <?= $d['mime_type'] === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' ?> fs-4 text-muted"></i>
                <div class="grow">
                    <div class="title"><?= e(t(PERMOHONAN_DOKUMEN[$d['doc_type']] ?? $d['doc_type'])) ?></div>
                    <div class="meta text-break" data-no-i18n><?= e($d['original_name']) ?> · <?= e(permohonan_saiz((int)$d['file_size'])) ?></div>
                </div>
                <div class="d-flex gap-1 flex-shrink-0">
                    <a href="dokumen-permohonan.php?id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener" class="btn btn-outline-mbas btn-sm"><i class="bi bi-eye"></i> <?= e(t('Lihat')) ?></a>
                    <a href="dokumen-permohonan.php?id=<?= (int)$d['id'] ?>&amp;muat=1" class="btn btn-light-mbas btn-sm" title="<?= e(t('Muat Turun')) ?>" aria-label="<?= e(t('Muat Turun')) ?>"><i class="bi bi-download"></i></a>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- Sejarah -->
        <div class="card-mbas">
            <div class="card-head"><div><h2><i class="bi bi-clock-history"></i> <?= e(t('Sejarah Permohonan')) ?></h2></div></div>
            <?php if (!$sejarah): ?>
                <div class="card-body-mbas text-muted"><?= e(t('Tiada rekod sejarah tindakan bagi permohonan ini.')) ?>
                    <div class="small mt-1"><?= e(t('Tarikh Permohonan')) ?>: <?= e($tarikh($detail['created_at'], true)) ?></div></div>
            <?php else: foreach ($sejarah as $s):
                $st = $s['action'] === 'application.create' ? 'submitted' : ($s['new']['status'] ?? '');
                [$sIco, $sTajuk] = [
                    'application.create'  => ['bi-send', 'Permohonan dihantar'],
                    'application.archive' => ['bi-archive', 'Permohonan Telah Disimpan'],
                    'application.restore' => ['bi-arrow-counterclockwise', 'Permohonan Dikembalikan ke Semakan Permohonan'],
                ][$s['action']] ?? ['bi-arrow-right-circle', 'Status dikemas kini'];
                if (in_array($s['action'], ['application.archive', 'application.restore'], true)) $st = ''; ?>
            <div class="list-row">
                <i class="bi <?= $sIco ?> fs-5 text-muted"></i>
                <div class="grow">
                    <div class="title"><?= e(t($sTajuk)) ?> <?= $st ? permohonan_badge($st) : '' ?></div>
                    <div class="meta"><span data-no-i18n><?= e($s['user_name'] ?? '—') ?></span> · <?= e($tarikh($s['created_at'], true)) ?></div>
                    <?php if (!empty($s['new']['interview_at'])): ?><div class="meta"><?= e(t('Temu duga')) ?>: <?= e($tarikh($s['new']['interview_at'], true)) ?></div><?php endif; ?>
                    <?php if (!empty($s['new']['status_note'])): ?><div class="meta text-break" data-no-i18n>“<?= e($s['new']['status_note']) ?>”</div><?php endif; ?>
                </div>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Status & tindakan -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-clipboard-pulse"></i> <?= e(t('Status & Tindakan')) ?></h2><div class="sub mono"><?= e($detail['ref_no']) ?></div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3 mb-3">
                    <div class="col-12"><div class="cell-sub"><?= e(t('Status Semasa')) ?></div><div><?= permohonan_badge($detail['status']) ?></div></div>
                    <?= pa_info('Tarikh Permohonan', $tarikh($detail['created_at'], true), 'col-12') ?>
                    <?php if ($detail['interview_at']): ?><?= pa_info('Tarikh & Masa Temu Duga', $tarikh($detail['interview_at'], true), 'col-12') ?><?php endif; ?>
                    <?php if ($detail['status'] === 'interview' && !$detail['interview_at']): ?>
                    <div class="col-12"><div class="alert-mbas warn mb-0"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Tarikh temu duga belum ditetapkan. Sila tetapkan tarikh dan masa temu duga.')) ?></div></div></div>
                    <?php endif; ?>
                    <?php if ($detail['decided_at']): ?>
                        <?= pa_info('Tarikh Keputusan', $tarikh($detail['decided_at'], true), 'col-12') ?>
                        <?= pa_info('Diputuskan Oleh', $detail['decided_by_name'], 'col-12') ?>
                    <?php endif; ?>
                    <?php if ($detail['status_note'] !== null && $detail['status_note'] !== ''): ?><?= pa_info('Catatan kepada Pemohon', $detail['status_note'], 'col-12') ?><?php endif; ?>
                </div>
                <?php if (!$tindakan): ?>
                    <div class="alert-mbas mb-0"><i class="bi bi-lock"></i><div><?= e(t('Keputusan akhir telah direkodkan. Tiada tindakan lanjut.')) ?></div></div>
                    <?php if ($bolehArkib): ?>
                    <?php if ($diarkib): ?>
                        <?= pa_info('Tarikh Disimpan', $tarikh($detail['archived_at'], true), 'col-12 mt-3') ?>
                        <?= pa_info('Disimpan Oleh', $detail['archived_by_name'], 'col-12 mt-2') ?>
                    <?php endif; ?>
                    <div class="d-grid mt-3">
                        <button type="button" class="btn btn-light-mbas" data-bs-toggle="modal" data-bs-target="#modalArkib">
                            <i class="bi <?= $diarkib ? 'bi-arrow-counterclockwise' : 'bi-archive' ?>"></i> <?= e(t($diarkib ? 'Kembalikan Permohonan' : 'Simpan Permohonan')) ?></button>
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if ($halangan): ?><div class="alert-mbas warn mb-3"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t($halangan)) ?></div></div><?php endif; ?>
                    <div class="d-grid gap-2">
                    <?php foreach ($tindakan as $k => $tk):
                        $cls = ['accept' => 'btn-mbas', 'interview' => 'btn-outline-mbas', 'approve' => 'btn-success', 'not_approve' => 'btn-outline-danger', 'reject' => 'btn-outline-danger'][$k];
                        $ico = ['accept' => 'bi-check2-square', 'interview' => 'bi-calendar-event', 'approve' => 'bi-check-circle', 'not_approve' => 'bi-x-circle', 'reject' => 'bi-slash-circle'][$k];
                        $label = ($k === 'interview' && $detail['status'] === 'interview' && $detail['interview_at']) ? 'Tukar Tarikh Temu Duga' : $tk['label']; ?>
                        <button type="button" class="btn <?= $cls ?>" data-aksi="<?= $k ?>" data-nota="<?= $tk['nota'] ?>" data-label="<?= e(t($label)) ?>"<?= ($k === 'approve' && $halangan) ? ' disabled' : '' ?>><i class="bi <?= $ico ?>"></i> <?= e(t($label)) ?></button>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($detail['status'] === 'approved'): ?>
        <!-- Surat Kelulusan / Tawaran -->
        <div class="card-mbas mb-4" id="surat">
            <div class="card-head"><div><h2><i class="bi bi-envelope-paper"></i> <?= e(t('Surat Kelulusan / Tawaran')) ?></h2><div class="sub"><?= e(t('Format sementara — menunggu format rasmi MBAS')) ?></div></div></div>
            <div class="card-body-mbas">
            <?php if (!$suratSiap): ?>
                <div class="alert-mbas warn mb-0"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Modul surat belum tersedia dalam pangkalan data ini (migrasi belum dijalankan).')) ?></div></div>
            <?php elseif ($suratAktif): ?>
                <div class="row g-3 mb-3">
                    <?= pa_info('No. Surat', $suratAktif['letter_no'], 'col-12', true) ?>
                    <div class="col-12"><div class="cell-sub"><?= e(t('Jenis Surat')) ?></div><div class="fw-semibold"><?= e(t(SURAT_JENIS[$suratAktif['letter_type']])) ?> <span class="badge-status badge-success"><?= e(t('Aktif')) ?></span></div></div>
                    <?= pa_info('Tarikh Dijana', $tarikh($suratAktif['issued_at'], true), 'col-12') ?>
                </div>
                <div class="d-grid gap-2">
                    <a href="surat.php?id=<?= (int)$suratAktif['id'] ?>" target="_blank" rel="noopener" class="btn btn-mbas"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('Lihat / Cetak Surat')) ?></a>
                    <a href="surat.php?id=<?= (int)$suratAktif['id'] ?>&amp;muat=1" class="btn btn-outline-mbas"><i class="bi bi-download"></i> <?= e(t('Muat Turun PDF')) ?></a>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalBatalSurat"><i class="bi bi-x-octagon"></i> <?= e(t('Batal Surat')) ?></button>
                </div>
            <?php else: ?>
                <?php if ($suratHalangan): ?>
                <div class="alert-mbas warn mb-0"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t($suratHalangan)) ?></div></div>
                <?php else: ?>
                <p class="small text-muted mb-3"><?= e(t('Belum ada surat aktif bagi permohonan ini. Pratonton surat sebelum menjana.')) ?></p>
                <label class="form-label" for="s_jenis"><?= e(t('Jenis Surat')) ?></label>
                <select class="form-select mb-3" id="s_jenis">
                    <?php foreach (SURAT_JENIS as $k => $lbl): ?><option value="<?= $k ?>"><?= e(t($lbl)) ?></option><?php endforeach; ?>
                </select>
                <div class="d-grid gap-2">
                    <a href="surat.php?pratonton=<?= (int)$detail['id'] ?>&amp;jenis=kelulusan" target="_blank" rel="noopener" class="btn btn-outline-mbas" id="s_pratonton"><i class="bi bi-eye"></i> <?= e(t('Pratonton Surat')) ?></a>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalJanaSurat"><i class="bi bi-file-earmark-plus"></i> <?= e(t('Jana Surat')) ?></button>
                </div>
                <?php endif; ?>
            <?php endif; ?>
            </div>
            <?php if (!empty($suratSejarah)): ?>
            <div class="card-head border-top"><div><h2 class="h6 mb-0"><?= e(t('Sejarah Surat')) ?></h2></div></div>
            <?php foreach ($suratSejarah as $sl): ?>
            <div class="list-row">
                <i class="bi bi-file-earmark-pdf fs-5 <?= $sl['status'] === 'issued' ? 'text-success' : 'text-muted' ?>"></i>
                <div class="grow">
                    <div class="title"><span class="mono"><?= e($sl['letter_no']) ?></span>
                        <?php if ($sl['status'] === 'issued'): ?><span class="badge-status badge-success"><?= e(t('Aktif')) ?></span><?php else: ?><span class="badge-status badge-neutral"><?= e(t('Dibatalkan')) ?></span><?php endif; ?></div>
                    <div class="meta"><?= e(t(SURAT_JENIS[$sl['letter_type']])) ?> · <?= e(t('Dijana')) ?> <?= e($tarikh($sl['issued_at'], true)) ?> · <span data-no-i18n><?= e($sl['issued_by_name'] ?? '—') ?></span></div>
                    <?php if ($sl['status'] === 'cancelled'): ?>
                    <div class="meta"><?= e(t('Dibatalkan')) ?> <?= e($tarikh($sl['cancelled_at'], true)) ?> · <span data-no-i18n><?= e($sl['cancelled_by_name'] ?? '—') ?></span></div>
                    <div class="meta text-break" data-no-i18n>“<?= e($sl['cancel_reason']) ?>”</div>
                    <?php endif; ?>
                </div>
                <a href="surat.php?id=<?= (int)$sl['id'] ?>" target="_blank" rel="noopener" class="btn btn-light-mbas btn-sm flex-shrink-0" title="<?= e(t('Lihat')) ?>" aria-label="<?= e(t('Lihat')) ?>"><i class="bi bi-eye"></i></a>
            </div>
            <?php endforeach; endif; ?>
        </div>
        <?php endif; ?>

        <!-- Lot -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-shop"></i> <?= e(t('Lot Dipohon')) ?></h2></div></div>
            <div class="card-body-mbas">
                <?php if ($detail['premise_id']): ?>
                <div class="row g-3">
                    <?= pa_info('No. Lot', $detail['lot_no'], 'col-12') ?>
                    <?= pa_info('Kod Premis', $detail['premise_code'], 'col-12', true) ?>
                    <?= pa_info('Lokasi', $detail['location'], 'col-12') ?>
                    <?= pa_info('Alamat', $detail['address'], 'col-12') ?>
                </div>
                <?php else: ?>
                <span class="text-muted"><?= e(t('Maklumat lot tidak lagi tersedia.')) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="alert-mbas"><i class="bi bi-info-circle"></i><div><?= e(t('Selepas Lulus, pemohon hadir ke kaunter MBAS untuk perjanjian, bayaran sewa dan deposit. Tiada bayaran dalam talian.')) ?></div></div>
    </div>
</div>

<?php if ($detail['status'] === 'approved' && $suratSiap): ?>
<?php if ($suratAktif): ?>
<!-- Modal batal surat -->
<div class="modal fade" id="modalBatalSurat" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="permohonan.php">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
            <input type="hidden" name="aksi" value="surat_batal">
            <input type="hidden" name="letter_id" value="<?= (int)$suratAktif['id'] ?>">
            <div class="modal-header"><h5 class="modal-title"><?= e(t('Batal Surat')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="mb-3"><?= e(t('Surat')) ?> <b class="mono"><?= e($suratAktif['letter_no']) ?></b> <?= e(t('akan dibatalkan. Rekod surat dikekalkan dalam sejarah dan surat baharu akan menggunakan nombor rujukan baharu.')) ?></p>
                <label class="form-label" for="s_sebab"><?= e(t('Sebab Pembatalan')) ?> <span class="req">*</span></label>
                <textarea class="form-control" id="s_sebab" name="sebab" rows="3" maxlength="255" required placeholder="Nyatakan sebab surat dibatalkan"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><?= e(t('Tutup')) ?></button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-x-octagon"></i> <?= e(t('Sahkan Pembatalan')) ?></button>
            </div>
        </form>
    </div>
</div>
<?php elseif (!$suratHalangan): ?>
<!-- Modal jana surat -->
<div class="modal fade" id="modalJanaSurat" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="permohonan.php">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
            <input type="hidden" name="aksi" value="surat_jana">
            <input type="hidden" name="jenis" id="s_jenis_post" value="kelulusan">
            <div class="modal-header"><h5 class="modal-title"><?= e(t('Jana Surat')) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="mb-2"><?= e(t('Jana surat bagi permohonan')) ?> <b class="mono"><?= e($detail['ref_no']) ?></b> · <span data-no-i18n><?= e($detail['full_name'] ?? $detail['user_name']) ?></span>?</p>
                <p class="mb-0 small text-muted"><?= e(t('Jenis Surat')) ?>: <b id="s_jenis_label"><?= e(t(SURAT_JENIS['kelulusan'])) ?></b>. <?= e(t('Surat akan disimpan dan boleh dimuat turun oleh pemohon melalui halaman Permohonan Saya.')) ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><?= e(t('Tutup')) ?></button>
                <button type="submit" class="btn btn-success"><i class="bi bi-file-earmark-plus"></i> <?= e(t('Sahkan & Jana')) ?></button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var sel = document.getElementById('s_jenis'), pra = document.getElementById('s_pratonton');
    if (!sel) return;
    sel.addEventListener('change', function () {
        pra.href = 'surat.php?pratonton=<?= (int)$detail['id'] ?>&jenis=' + encodeURIComponent(sel.value);
        document.getElementById('s_jenis_post').value = sel.value;
        document.getElementById('s_jenis_label').textContent = sel.options[sel.selectedIndex].text;
    });
});
</script>
<?php endif; ?>
<?php endif; ?>

<?php if (!$tindakan && $bolehArkib): ?>
<!-- Modal pengesahan arkib / pulihkan -->
<div class="modal fade" id="modalArkib" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="permohonan.php">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
            <input type="hidden" name="aksi" value="<?= $diarkib ? 'pulihkan' : 'arkib' ?>">
            <div class="modal-header">
                <h5 class="modal-title"><?= e(t($diarkib ? 'Kembalikan Permohonan' : 'Simpan Permohonan')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2"><?= e(t('No. Permohonan')) ?> <b class="mono"><?= e($detail['ref_no']) ?></b> · <span data-no-i18n><?= e($detail['full_name'] ?? $detail['user_name']) ?></span> · <?= permohonan_badge($detail['status']) ?></p>
                <p class="mb-0 text-muted"><?= e(t($diarkib
                    ? 'Permohonan akan dikembalikan ke senarai Semakan Permohonan. Status asal permohonan dikekalkan.'
                    : 'Permohonan akan dipindahkan ke senarai Permohonan Disimpan. Rekod, status dan dokumen tidak dipadam atau diubah, dan boleh dikembalikan bila-bila masa.')) ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><?= e(t('Batal')) ?></button>
                <button type="submit" class="btn btn-mbas"><i class="bi <?= $diarkib ? 'bi-arrow-counterclockwise' : 'bi-archive' ?>"></i> <?= e(t($diarkib ? 'Sahkan Kembalikan' : 'Sahkan Simpan')) ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($tindakan): ?>
<!-- Modal tindakan status -->
<div class="modal fade" id="modalTindakan" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="permohonan.php" id="formTindakan" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
            <input type="hidden" name="status_semasa" value="<?= e($detail['status']) ?>">
            <input type="hidden" name="aksi" id="t_aksi" value="<?= e($postAksi) ?>">
            <div class="modal-header">
                <h5 class="modal-title" id="t_title"><?= e(t('Kemas Kini Status')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3"><?= e(t('No. Permohonan')) ?> <b class="mono"><?= e($detail['ref_no']) ?></b> · <span data-no-i18n><?= e($detail['full_name'] ?? $detail['user_name']) ?></span></p>
                <div class="mb-3" id="t_wrapTemu">
                    <label class="form-label" for="t_interview"><?= e(t('Tarikh & Masa Temu Duga')) ?> <span class="req">*</span></label>
                    <input type="datetime-local" class="form-control<?= isset($errors['interview_at']) ? ' is-invalid' : '' ?>" id="t_interview" name="interview_at" value="<?= e($postForm['interview_at']) ?>" min="<?= date('Y-m-d\TH:i') ?>">
                    <div class="invalid-feedback<?= isset($errors['interview_at']) ? ' d-block' : '' ?>"><?= e(t($errors['interview_at'] ?? 'Sila pilih tarikh dan masa temu duga.')) ?></div>
                </div>
                <div>
                    <label class="form-label" for="t_nota"><?= e(t('Catatan kepada Pemohon')) ?> <span class="req" id="t_req">*</span><span class="text-muted fw-normal" id="t_opt">(<?= e(t('pilihan')) ?>)</span></label>
                    <textarea class="form-control<?= isset($errors['nota']) ? ' is-invalid' : '' ?>" id="t_nota" name="nota" rows="3" maxlength="255" placeholder="Catatan ini akan dipaparkan kepada pemohon"><?= e($postForm['nota']) ?></textarea>
                    <div class="invalid-feedback<?= isset($errors['nota']) ? ' d-block' : '' ?>"><?= e(t($errors['nota'] ?? 'Sila nyatakan sebab / catatan untuk pemohon.')) ?></div>
                    <div class="form-text" id="t_hintTemu"><?= e(t('Contoh: lokasi temu duga dan dokumen asal yang perlu dibawa.')) ?></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><?= e(t('Batal')) ?></button>
                <button type="submit" class="btn btn-mbas" id="t_submit"><i class="bi bi-check-lg"></i> <?= e(t('Sahkan')) ?></button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('modalTindakan'), modal = new bootstrap.Modal(el), form = document.getElementById('formTindakan');
    var aksi = document.getElementById('t_aksi'), nota = document.getElementById('t_nota'), temu = document.getElementById('t_interview');
    function setup(btn, keep) {
        var k = btn.getAttribute('data-aksi'), wajib = btn.getAttribute('data-nota') === 'wajib', isTemu = k === 'interview';
        aksi.value = k;
        document.getElementById('t_title').textContent = btn.getAttribute('data-label');
        document.getElementById('t_wrapTemu').classList.toggle('d-none', !isTemu);
        document.getElementById('t_hintTemu').classList.toggle('d-none', !isTemu);
        document.getElementById('t_req').classList.toggle('d-none', !wajib);
        document.getElementById('t_opt').classList.toggle('d-none', wajib);
        nota.required = wajib; temu.required = isTemu;
        var sub = document.getElementById('t_submit');
        sub.className = 'btn ' + (/^(reject|not_approve)$/.test(k) ? 'btn-danger' : (k === 'approve' ? 'btn-success' : 'btn-mbas'));
        if (!keep) {
            nota.value = ''; temu.value = ''; form.classList.remove('was-validated');
            form.querySelectorAll('.is-invalid').forEach(function (i) { i.classList.remove('is-invalid'); });
            form.querySelectorAll('.invalid-feedback.d-block').forEach(function (i) { i.classList.remove('d-block'); });
        }
    }
    document.querySelectorAll('[data-aksi]').forEach(function (btn) {
        btn.addEventListener('click', function () { setup(btn, false); modal.show(); });
    });
    form.addEventListener('submit', function (ev) {
        nota.value = nota.value.trim();
        if (!form.checkValidity()) { ev.preventDefault(); form.classList.add('was-validated'); return; }
        var b = document.getElementById('t_submit'); b.disabled = true;
    });
    // Ralat pelayan: buka semula modal dengan tindakan yang sama
    var again = aksi.value && document.querySelector('[data-aksi="' + aksi.value + '"]');
    if (again && <?= $errors && !isset($errors['_']) ? 'true' : 'false' ?>) { setup(again, true); modal.show(); }
});
</script>
<?php endif; ?>

<?php
/* ======================= SENARAI PERMOHONAN ======================= */
else:
    page_header('Semakan Permohonan', t('Semak, proses dan rekod keputusan permohonan sewaan Rumah Kedai MBAS.'),
        permohonan_arkib_ready() ? '<a href="arkib-permohonan.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-archive"></i> ' . e(t('Permohonan Disimpan')) . ' <span class="chip ms-1 py-0 px-2">' . number_format($bilArkib) . '</span></a>' : '');
    $tabUrl = fn($k) => 'permohonan.php' . (($q = http_build_query(array_filter(['tab' => $k === 'semua' ? null : $k] + $f))) ? "?$q" : '');
    $bilBaharu = (int)($ringkas['baharu'] ?? 0);
    $bilProses = $bilBaharu + (int)($ringkas['proses'] ?? 0);   // semua yang belum ada keputusan akhir
?>
<div class="stat-grid pm-stats">
    <?= stat_card('Jumlah Permohonan', number_format((int)($ringkas['jumlah'] ?? 0)), 'bi-file-earmark-text', t('Keseluruhan permohonan aktif')) ?>
    <?= stat_card('Diluluskan', number_format((int)($ringkas['lulus'] ?? 0)), 'bi-check-lg', t('Keputusan lulus'), 'green') ?>
    <?= stat_card('Dalam Proses', number_format($bilProses), 'bi-clock', e(sprintf(t('Termasuk %d menunggu semakan'), $bilBaharu)), 'yellow') ?>
    <?= stat_card('Tidak Berjaya', number_format((int)($ringkas['gagal'] ?? 0)), 'bi-x-lg', t('Ditolak / tidak lulus'), 'red') ?>
</div>

<div class="card-mbas pm-toolbar">
    <nav class="pm-tabs" aria-label="<?= e(t('Status')) ?>">
        <?php foreach (PERMOHONAN_TABS as $k => [$label]): ?>
            <a href="<?= e($tabUrl($k)) ?>" class="pm-tab<?= $tab === $k ? ' active' : '' ?><?= $k === 'baharu' && $tabCounts[$k] ? ' ada-baharu' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($k === 'lulus' && current_lang() === 'en' ? PERMOHONAN_STATUS_EN['approved'] : t($label)) /* 'Lulus' dalam kamus umum = butang "Approve" */ ?>
                <span class="pm-tab-n"><?= number_format((int)$tabCounts[$k]) ?></span></a>
        <?php endforeach; ?>
    </nav>
    <form class="pm-filter" method="get" action="permohonan.php" data-server-filter>
        <?php if ($tab !== 'semua'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
        <div class="search-box pm-filter-q"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="<?= e(t('Cari no. rujukan, pemohon, No. KP atau lokasi...')) ?>" aria-label="<?= e(t('Carian')) ?>"></div>
        <select class="form-select" name="lokasi" aria-label="<?= e(t('Lokasi')) ?>">
            <option value=""><?= e(t('Semua Lokasi')) ?></option>
            <?php foreach ($lokasi as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $f['lokasi'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-mbas"><i class="bi bi-funnel"></i> <?= e(t('Cari')) ?></button>
        <?php if (array_filter($f)): ?><a href="<?= e($tab === 'semua' ? 'permohonan.php' : 'permohonan.php?tab=' . $tab) ?>" class="btn btn-link btn-sm pm-reset"><?= e(t('Set semula')) ?></a><?php endif; ?>
    </form>
</div>

<div class="pm-layout">
<div class="card-mbas pm-list">
    <div class="card-head pm-list-head"><div><h2><i class="bi bi-clipboard-check"></i> <?= e(t('Senarai Permohonan')) ?></h2><div class="sub"><?= e(sprintf(t('%d permohonan'), $total)) ?></div></div></div>
    <?php if (!$apps): ?>
        <div class="empty-state">
            <i class="bi bi-clipboard"></i>
            <p class="mb-0"><?= e(t(array_filter($f) ? 'Tiada permohonan yang sepadan dengan carian anda.' : 'Tiada permohonan dalam kategori ini.')) ?></p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas pm-table mb-0">
            <thead><tr>
                <th><?= e(t('No. Rujukan')) ?></th><th><?= e(t('Pemohon')) ?></th><th><?= e(t('Lokasi')) ?></th>
                <th><?= e(t('Alamat / Keterangan')) ?></th><th><?= e(t('Status')) ?></th><th class="text-end"><?= e(t('Tindakan')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($apps as $a):
                $tarikh = date('d/m/Y', strtotime($a['created_at']));
                $semak = $a['status'] === 'submitted';
                $tiada = t('Belum direkodkan'); ?>
                <tr class="pm-row" tabindex="0" aria-selected="false"
                    data-app-ref="<?= e($a['ref_no']) ?>" data-app-pemohon="<?= e($a['pemohon']) ?>" data-app-tarikh="<?= e($tarikh) ?>"
                    data-app-lokasi="<?= e($a['location'] ?? '—') ?>" data-app-lot="<?= e($a['lot_no'] !== null ? $a['lot_no'] . ' · ' . $a['premise_code'] : '—') ?>"
                    data-app-alamat="<?= e($a['location_detail'] ?: ($a['location'] !== null ? $tiada : '—')) ?>"
                    data-app-keadaan="<?= e($a['status']) ?>" data-app-url="permohonan.php?id=<?= (int)$a['id'] ?>">
                    <td class="pm-ref"><span class="mono fw-semibold"><?= e($a['ref_no']) ?></span>
                        <div class="cell-sub text-nowrap" title="<?= e(t('Tarikh Permohonan')) ?>"><i class="bi bi-calendar3"></i> <?= $tarikh ?></div></td>
                    <td class="pm-pemohon"><span class="fw-semibold" data-no-i18n><?= e($a['pemohon']) ?></span>
                        <div class="cell-sub" data-no-i18n><?= e($a['business_name'] ?: '—') ?></div></td>
                    <td class="pm-lokasi"><?= $a['location'] !== null ? '<span data-no-i18n>' . e($a['location']) . '</span><div class="cell-sub" data-no-i18n>' . e($a['lot_no']) . ' · ' . e($a['premise_code']) . '</div>' : '—' ?></td>
                    <td class="pm-alamat" data-no-i18n<?= $a['location_detail'] ? ' title="' . e($a['location_detail']) . '"' : '' ?>><?= $a['location_detail']
                        ? e(mb_strimwidth($a['location_detail'], 0, 70, '…'))
                        : '<span class="text-muted small">' . e($a['location'] !== null ? t('Keterangan lokasi belum direkodkan') : '—') . '</span>' ?></td>
                    <td class="pm-status"><?= permohonan_badge($a['status']) ?>
                        <?php if ($a['status'] === 'interview' && $a['interview_at']): ?><div class="cell-sub text-nowrap"><i class="bi bi-calendar-event"></i> <?= date('d/m/Y, h:i A', strtotime($a['interview_at'])) ?></div><?php endif; ?></td>
                    <td class="text-end"><a href="permohonan.php?id=<?= (int)$a['id'] ?>" class="btn <?= $semak ? 'btn-semak' : 'btn-outline-mbas' ?> btn-sm text-nowrap" title="<?= e(t($semak ? 'Semak' : 'Lihat Butiran')) ?>"><i class="bi <?= $semak ? 'bi-clipboard-check' : 'bi-eye' ?>"></i> <?= e(t($semak ? 'Semak' : 'Lihat')) ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, $perPage) ?>
    <?php endif; ?>
</div>

<aside class="card-mbas pm-panel" aria-live="polite">
    <div class="card-head"><div><h2><i class="bi bi-info-circle-fill"></i> <?= e(t('Maklumat Permohonan Terpilih')) ?></h2></div></div>
    <div class="card-body-mbas">
        <div class="pm-panel-kosong" data-pm-kosong>
            <i class="bi bi-file-earmark-check"></i>
            <p class="mb-0"><?= e(t('Sila pilih satu permohonan untuk melihat butiran lengkap.')) ?></p>
        </div>
        <dl class="pm-panel-dl" data-pm-isi hidden>
            <dt><?= e(t('No. Rujukan')) ?></dt><dd class="mono fw-semibold" data-no-i18n data-pm="ref"></dd>
            <dt><?= e(t('Nama Pemohon')) ?></dt><dd data-no-i18n data-pm="pemohon"></dd>
            <dt><?= e(t('Status')) ?></dt><dd>
                <?php foreach (array_keys(PERMOHONAN_STATUS) as $kod): ?><span data-pm-status="<?= e($kod) ?>" hidden><?= permohonan_badge($kod) ?></span><?php endforeach; ?></dd>
            <dt><?= e(t('Tarikh Permohonan')) ?></dt><dd data-no-i18n data-pm="tarikh"></dd>
            <dt><?= e(t('Lokasi Rumah Kedai')) ?></dt><dd data-no-i18n data-pm="lokasi"></dd>
            <dt><?= e(t('No. Lot')) ?></dt><dd data-no-i18n data-pm="lot"></dd>
            <dt><?= e(t('Alamat / Keterangan')) ?></dt><dd data-no-i18n data-pm="alamat"></dd>
        </dl>
        <a href="#" class="btn btn-mbas w-100 disabled" data-pm="url" aria-disabled="true" tabindex="-1"><i class="bi bi-file-earmark-text"></i> <?= e(t('Lihat Butiran Lengkap')) ?> <i class="bi bi-arrow-right"></i></a>
        <?php if ($apps): ?><p class="pm-panel-hint"><i class="bi bi-hand-index"></i> <?= e(t('Klik pada baris permohonan untuk melihat ringkasannya di sini.')) ?></p><?php endif; ?>
    </div>
</aside>
</div>

<?php if ($apps): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var panel = document.querySelector('.pm-panel');
    var rows = document.querySelectorAll('.pm-row');
    if (!panel || !rows.length) return;
    var btn = panel.querySelector('[data-pm="url"]');
    function pilih(row) {
        rows.forEach(function (r) { r.classList.remove('is-selected'); r.setAttribute('aria-selected', 'false'); });
        row.classList.add('is-selected'); row.setAttribute('aria-selected', 'true');
        panel.querySelector('[data-pm-kosong]').hidden = true;
        panel.querySelector('[data-pm-isi]').hidden = false;
        ['ref', 'pemohon', 'tarikh', 'lokasi', 'lot', 'alamat'].forEach(function (k) {
            panel.querySelector('[data-pm="' + k + '"]').textContent = row.getAttribute('data-app-' + k) || '';
        });
        var st = row.getAttribute('data-app-keadaan');
        panel.querySelectorAll('[data-pm-status]').forEach(function (b) { b.hidden = b.getAttribute('data-pm-status') !== st; });
        btn.setAttribute('href', row.getAttribute('data-app-url'));
        btn.classList.remove('disabled'); btn.removeAttribute('aria-disabled'); btn.removeAttribute('tabindex');
    }
    rows.forEach(function (row) {
        row.addEventListener('click', function (ev) {
            if (ev.target.closest('a, button')) return;   // butang Semak / Lihat kekal membuka butiran
            pilih(row);
            if (window.matchMedia('(max-width: 1199.98px)').matches) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
        row.addEventListener('keydown', function (ev) {
            if (ev.target !== row) return;
            if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); pilih(row); }
        });
    });
});
</script>
<?php endif; ?>
<?php endif;
require __DIR__ . '/includes/footer.php';
