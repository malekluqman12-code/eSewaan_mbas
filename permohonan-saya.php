<?php
/**
 * Permohonan Saya (Pemohon) — senarai & butiran permohonan sewaan Rumah Kedai milik pemohon yang log masuk.
 *  - Senarai: penapis status, carian no. rujukan / lokasi / perniagaan, pagination
 *  - ?id=ID : butiran permohonan (status, keputusan, lot, perniagaan, dokumen sokongan,
 *              Surat Kelulusan / Tawaran yang AKTIF jika permohonan Lulus — dimuat turun melalui surat.php)
 * Baca sahaja. Pemohon hanya boleh melihat permohonan sendiri.
 */
$PAGE = 'permohonan-saya'; $TITLE = 'Permohonan Saya'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/permohonan.php';

$me = current_user();
$siap = permohonan_ready();
$en = current_lang() === 'en';
$statusLabel = fn($k) => $en ? (PERMOHONAN_STATUS_EN[$k] ?? $k) : (PERMOHONAN_STATUS[$k] ?? $k);

$detail = null;
if ($siap && isset($_GET['id'])) {
    $detail = permohonan_milik((int)$_GET['id'], $me['uid']);
    if (!$detail) {
        set_flash(e(t('Permohonan tidak dijumpai.')), false);
        header('Location: permohonan-saya.php'); exit;
    }
}

$f = [
    'q'      => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
    'status' => isset(PERMOHONAN_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '',
];
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = 0; $apps = [];
if ($siap && !$detail) {
    $where = 'a.user_id = ?'; $args = [(int)$me['uid']];
    if ($f['status'] !== '') { $where .= ' AND a.status = ?'; $args[] = $f['status']; }
    if ($f['q'] !== '') {
        $where .= ' AND (a.ref_no LIKE ? OR l.name LIKE ? OR p.lot_no LIKE ? OR a.business_name LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        array_push($args, $like, $like, $like, $like);
    }
    $from = 'FROM applications a LEFT JOIN premises p ON p.id = a.premise_id LEFT JOIN locations l ON l.id = p.location_id WHERE ' . $where;
    $total = (int)db_value("SELECT COUNT(*) $from", $args);
    $page = min($page, max(1, (int)ceil($total / $perPage)));
    $apps = db_run("SELECT a.id, a.ref_no, a.status, a.business_name, a.created_at, p.code AS premise_code, p.lot_no, l.name AS location
                    $from ORDER BY a.created_at DESC, a.id DESC LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $args)->fetchAll();
}

require __DIR__ . '/includes/header.php';

$tarikh = fn($d, $jam = false) => $d ? date($jam ? 'd/m/Y, h:i A' : 'd/m/Y', strtotime($d)) : null;
function ps_info($label, $value, $cls = 'col-sm-6', $mono = false)
{
    return '<div class="' . $cls . '"><div class="pp-info-box"><div class="cell-sub">' . e(t($label)) . '</div>'
         . '<div class="fw-semibold text-break' . ($mono ? ' mono' : '') . '" data-no-i18n>' . ($value !== null && $value !== '' ? e($value) : '<span class="text-muted">—</span>') . '</div></div></div>';
}

/* ======================= BUTIRAN PERMOHONAN ======================= */
if ($detail):
    $CRUMB = 'Permohonan Saya';
    $docs = permohonan_dokumen($detail['id']);
    $surat = null;
    if ($detail['status'] === 'approved') {
        require_once __DIR__ . '/includes/surat.php';
        $surat = surat_aktif($detail['id']);   // surat dibatalkan tidak dipaparkan kepada pemohon
    }
    page_header('Butiran Permohonan', $detail['ref_no'],
        '<a href="permohonan-saya.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-left"></i> ' . e(t('Kembali ke Senarai')) . '</a>');
    $s = $detail['status'];
    $nota = [
        'submitted'    => 'Permohonan anda telah diterima dan sedang menunggu semakan oleh pihak MBAS.',
        'accepted'     => 'Permohonan anda lengkap dan diterima untuk diproses.',
        'interview'    => 'Anda dipanggil untuk temu duga. Sila rujuk tarikh dan masa temu duga.',
        'approved'     => 'Tahniah! Permohonan anda telah diluluskan. Sila hadir ke kaunter MBAS untuk urusan selanjutnya.',
        'not_approved' => 'Harap maaf, permohonan anda tidak diluluskan.',
        'rejected'     => 'Permohonan anda ditolak semasa semakan.',
    ][$s] ?? '';
?>
<div class="row g-4">
    <div class="col-lg-8">
        <!-- Status -->
        <div class="card-mbas pp-accent mb-4">
            <div class="card-head">
                <div><h2><i class="bi bi-clipboard-pulse"></i> <?= e(t('Status Permohonan')) ?></h2><div class="sub mono"><?= e($detail['ref_no']) ?></div></div>
                <?= permohonan_badge($s) ?>
            </div>
            <div class="card-body-mbas">
                <?php if ($nota): ?><div class="alert-mbas <?= $s === 'approved' ? 'ok' : (in_array($s, PERMOHONAN_TIDAK_LULUS, true) ? 'warn' : '') ?> mb-3"><i class="bi <?= $s === 'approved' ? 'bi-patch-check-fill' : (in_array($s, PERMOHONAN_TIDAK_LULUS, true) ? 'bi-exclamation-circle-fill' : 'bi-info-circle-fill') ?>"></i><div><?= e(t($nota)) ?></div></div><?php endif; ?>
                <div class="row g-3">
                    <?= ps_info('Tarikh Permohonan', $tarikh($detail['created_at'], true)) ?>
                    <?= ps_info('Kemas Kini Terakhir', $tarikh($detail['updated_at'], true)) ?>
                    <?php if ($detail['interview_at']): ?><?= ps_info('Tarikh & Masa Temu Duga', $tarikh($detail['interview_at'], true)) ?><?php endif; ?>
                    <?php if ($detail['decided_at']): ?><?= ps_info('Tarikh Keputusan', $tarikh($detail['decided_at'], true)) ?><?php endif; ?>
                    <?php if ($detail['status_note'] !== null && $detail['status_note'] !== ''): ?><?= ps_info('Catatan MBAS', $detail['status_note'], 'col-12') ?><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Perniagaan -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-briefcase"></i> <?= e(t('Maklumat Perniagaan')) ?></h2></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <?= ps_info('Nama Perniagaan', $detail['business_name']) ?>
                    <?= ps_info('Jenis Perniagaan', $detail['business_type']) ?>
                    <div class="col-12"><div class="cell-sub"><?= e(t('Tujuan Sewaan')) ?></div>
                        <div class="text-break" style="white-space:pre-line" data-no-i18n><?= $detail['purpose'] !== null && $detail['purpose'] !== '' ? e($detail['purpose']) : '<span class="text-muted">—</span>' ?></div></div>
                </div>
            </div>
        </div>

        <!-- Dokumen -->
        <div class="card-mbas">
            <div class="card-head"><div><h2><i class="bi bi-folder2-open"></i> <?= e(t('Dokumen Sokongan')) ?></h2><div class="sub"><?= e(t('Dokumen yang dihantar bersama permohonan')) ?></div></div></div>
            <?php if (!$docs): ?>
                <div class="card-body-mbas text-muted"><?= e(t('Tiada dokumen sokongan direkodkan bagi permohonan ini.')) ?></div>
            <?php else: ?>
            <?php foreach ($docs as $d): ?>
            <div class="list-row">
                <span class="pp-doc-ic<?= $d['mime_type'] === 'application/pdf' ? ' pdf' : '' ?>"><i class="bi <?= $d['mime_type'] === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' ?>"></i></span>
                <div class="grow">
                    <div class="title"><?= e(t(PERMOHONAN_DOKUMEN[$d['doc_type']] ?? $d['doc_type'])) ?></div>
                    <div class="meta text-break" data-no-i18n><?= e($d['original_name']) ?> · <?= e(permohonan_saiz((int)$d['file_size'])) ?></div>
                </div>
                <div class="d-flex gap-1 flex-shrink-0">
                    <a href="dokumen-permohonan.php?id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener" class="btn btn-outline-mbas btn-sm"><i class="bi bi-eye"></i> <?= e(t('Lihat')) ?></a>
                    <a href="dokumen-permohonan.php?id=<?= (int)$d['id'] ?>&amp;muat=1" class="btn btn-light-mbas btn-sm" title="<?= e(t('Muat Turun')) ?>" aria-label="<?= e(t('Muat Turun')) ?>"><i class="bi bi-download"></i></a>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($s === 'approved'): ?>
        <!-- Surat Kelulusan / Tawaran -->
        <div class="card-mbas pp-accent mb-4" id="surat">
            <div class="card-head"><div><h2><i class="bi bi-envelope-paper"></i> <?= e(t('Surat Kelulusan / Tawaran')) ?></h2></div></div>
            <div class="card-body-mbas">
            <?php if ($surat): ?>
                <div class="row g-3 mb-3">
                    <?= ps_info('No. Surat', $surat['letter_no'], 'col-12', true) ?>
                    <?= ps_info('Jenis Surat', t(SURAT_JENIS[$surat['letter_type']]), 'col-12') ?>
                    <?= ps_info('Tarikh Dikeluarkan', $tarikh($surat['issued_at'], true), 'col-12') ?>
                </div>
                <div class="d-grid gap-2">
                    <a href="surat.php?id=<?= (int)$surat['id'] ?>" target="_blank" rel="noopener" class="btn btn-mbas"><i class="bi bi-file-earmark-pdf"></i> <?= e(t('Lihat Surat')) ?></a>
                    <a href="surat.php?id=<?= (int)$surat['id'] ?>&amp;muat=1" class="btn btn-outline-mbas"><i class="bi bi-download"></i> <?= e(t('Muat Turun Surat')) ?></a>
                </div>
                <p class="small text-muted mt-3 mb-0"><?= e(t('Sila bawa surat ini ke kaunter MBAS untuk urusan perjanjian dan bayaran.')) ?></p>
            <?php else: ?>
                <div class="alert-mbas mb-0"><i class="bi bi-hourglass-split"></i><div><?= e(t('Surat kelulusan sedang disediakan oleh pihak MBAS.')) ?></div></div>
            <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <!-- Lot -->
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-shop"></i> <?= e(t('Lot Dipohon')) ?></h2></div></div>
            <div class="card-body-mbas">
                <?php if ($detail['premise_id']): ?>
                <div class="row g-3">
                    <?= ps_info('No. Lot', $detail['lot_no'], 'col-12') ?>
                    <?= ps_info('Kod Premis', $detail['premise_code'], 'col-12', true) ?>
                    <?= ps_info('Lokasi', $detail['location'], 'col-12') ?>
                    <?= ps_info('Alamat', $detail['address'], 'col-12') ?>
                    <?= ps_info('Saiz', $detail['size_desc'], 'col-12') ?>
                </div>
                <?php else: ?>
                <span class="text-muted"><?= e(t('Maklumat lot tidak lagi tersedia.')) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="alert-mbas"><i class="bi bi-info-circle"></i><div><?= e(t('Bayaran sewa dan deposit dibuat di kaunter MBAS selepas permohonan diluluskan. Tiada bayaran dalam talian.')) ?></div></div>
    </div>
</div>

<?php
/* ======================= SENARAI PERMOHONAN ======================= */
else:
    page_header('Permohonan Saya', t('Semua permohonan sewaan Rumah Kedai anda.'),
        '<a href="permohonan-baharu.php" class="btn btn-mbas btn-sm"><i class="bi bi-plus-lg"></i> ' . e(t('Permohonan Baharu')) . '</a>');

    if (!$siap): ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Maklumat permohonan belum tersedia. Sila hubungi kaunter MBAS untuk maklumat lanjut.')) ?></div></div>
<?php else: ?>
<div class="card-mbas">
    <div class="card-head"><div><h2><i class="bi bi-clipboard-data"></i> <?= e(t('Senarai Permohonan')) ?></h2><div class="sub"><?= e(sprintf(t('%d permohonan'), $total)) ?></div></div></div>
    <form class="filter-bar" method="get" action="permohonan-saya.php" data-server-filter>
            <div class="search-box"><i class="bi bi-search"></i>
                <input type="search" class="form-control" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="<?= e(t('Cari no. rujukan, lokasi atau perniagaan...')) ?>" aria-label="<?= e(t('Carian')) ?>"></div>
            <select class="form-select" name="status" aria-label="<?= e(t('Status')) ?>">
                <option value=""><?= e(t('Semua Status')) ?></option>
                <?php foreach (PERMOHONAN_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($statusLabel($k)) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> <?= e(t('Tapis')) ?></button>
            <?php if (array_filter($f)): ?><a href="permohonan-saya.php" class="btn btn-link btn-sm"><?= e(t('Set semula')) ?></a><?php endif; ?>
    </form>
    <?php if (!$apps): ?>
        <div class="empty-state">
            <?php if (array_filter($f)): ?>
                <i class="bi bi-search"></i>
                <h3 class="h6 mt-3"><?= e(t('Tiada permohonan yang sepadan dengan carian anda.')) ?></h3>
                <a href="permohonan-saya.php" class="btn btn-light-mbas btn-sm mt-2"><i class="bi bi-arrow-counterclockwise"></i> <?= e(t('Set semula')) ?></a>
            <?php else: ?>
                <i class="bi bi-clipboard"></i>
                <h3 class="h6 mt-3"><?= e(t('Anda belum mempunyai sebarang permohonan.')) ?></h3>
                <p class="mb-3"><?= e(t('Pilih lot Rumah Kedai yang kosong untuk memulakan permohonan.')) ?></p>
                <a href="cari-lot.php" class="btn btn-mbas btn-sm"><i class="bi bi-search"></i> <?= e(t('Cari Lot Rumah Kedai')) ?></a>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas mb-0">
            <thead><tr>
                <th><?= e(t('No. Rujukan')) ?></th><th><?= e(t('Lokasi Rumah Kedai')) ?></th><th class="d-none d-md-table-cell"><?= e(t('Nama Perniagaan')) ?></th>
                <th><?= e(t('Tarikh Permohonan')) ?></th><th><?= e(t('Status')) ?></th><th class="text-end"><?= e(t('Tindakan')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($apps as $a): ?>
                <tr>
                    <td class="mono fw-semibold"><?= e($a['ref_no']) ?></td>
                    <td><?= $a['location'] !== null ? e($a['location']) . '<div class="cell-sub">' . e($a['lot_no']) . ' · ' . e($a['premise_code']) . '</div>' : '—' ?></td>
                    <td class="d-none d-md-table-cell" data-no-i18n><?= $a['business_name'] !== null && $a['business_name'] !== '' ? e($a['business_name']) : '—' ?></td>
                    <td class="text-nowrap"><?= date('d/m/Y', strtotime($a['created_at'])) ?></td>
                    <td><?= permohonan_badge($a['status']) ?></td>
                    <td class="text-end"><a href="permohonan-saya.php?id=<?= (int)$a['id'] ?>" class="btn btn-outline-mbas btn-sm text-nowrap"><i class="bi bi-eye"></i> <?= e(t('Lihat Butiran')) ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, $perPage) ?>
    <?php endif; ?>
</div>
<?php endif;
endif;
require __DIR__ . '/includes/footer.php';
