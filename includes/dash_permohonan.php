<?php
/**
 * Dashboard Admin MBAS — skop Rumah Kedai MBAS (dimuat oleh dashboard.php).
 * Ringkasan permohonan sewaan, permohonan terkini dan tugasan semakan.
 * Semua angka dibaca daripada jadual `applications` (SELECT sahaja).
 * (Dashboard lama berasaskan modul premis/sewaan/kewangan: includes/dash_admin.php — tidak digunakan lagi.)
 */
require_once __DIR__ . '/permohonan.php';

$boleh = can('sewaan');               // Semakan Permohonan memerlukan modul `sewaan`
$siap  = permohonan_ready();
$tarikh = fn($d, $jam = false) => $d ? date($jam ? 'd/m/Y, h:i A' : 'd/m/Y', strtotime($d)) : '—';

page_header('Selamat datang, ' . $USER['name'], 'Ringkasan permohonan sewaan Rumah Kedai MBAS, ' . date('d/m/Y') . '.',
    $boleh && $siap ? '<a href="permohonan.php?tab=baharu" class="btn btn-mbas"><i class="bi bi-clipboard-check"></i> ' . e(t('Semakan Permohonan')) . '</a>' : '');

if (!$boleh): ?>
    <div class="card-mbas">
        <div class="empty-state">
            <i class="bi bi-shield-lock"></i>
            <h2 class="h5 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Tiada capaian Semakan Permohonan')) ?></h2>
            <p class="mb-0"><?= e(t('Akaun anda belum diberikan kebenaran untuk menyemak permohonan. Sila hubungi pentadbir sistem.')) ?></p>
        </div>
    </div>
<?php return; endif;

if (!$siap): ?>
    <div class="alert-mbas warn"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Modul permohonan belum tersedia dalam pangkalan data ini (migrasi belum dijalankan).')) ?></div></div>
<?php return; endif;

$r = array_map('intval', (array)db_row("SELECT COUNT(*) AS jumlah,
        IFNULL(SUM(status = 'submitted'), 0) AS baharu,
        IFNULL(SUM(status IN ('accepted', 'interview')), 0) AS proses,
        IFNULL(SUM(status = 'approved'), 0) AS lulus,
        IFNULL(SUM(status = 'not_approved'), 0) AS tidak_lulus,
        IFNULL(SUM(status = 'rejected'), 0) AS ditolak,
        IFNULL(SUM(DATE(created_at) = CURDATE()), 0) AS hari_ini,
        IFNULL(SUM(status = 'accepted'), 0) AS diterima,
        IFNULL(SUM(status = 'interview' AND interview_at >= NOW()), 0) AS temu_akan,
        IFNULL(SUM(status = 'interview' AND (interview_at IS NULL OR interview_at < NOW())), 0) AS temu_lepas
    FROM applications"));

$terkini = db_run("SELECT a.id, a.ref_no, a.status, a.created_at, COALESCE(o.full_name, u.name) AS pemohon,
                          p.lot_no, p.code AS premise_code, l.name AS location
                     FROM applications a JOIN users u ON u.id = a.user_id
                LEFT JOIN owners o ON o.user_id = a.user_id
                LEFT JOIN premises p ON p.id = a.premise_id LEFT JOIN locations l ON l.id = p.location_id
                 ORDER BY a.created_at DESC, a.id DESC LIMIT 6")->fetchAll();

$temuduga = db_run("SELECT a.id, a.ref_no, a.interview_at, COALESCE(o.full_name, u.name) AS pemohon
                      FROM applications a JOIN users u ON u.id = a.user_id LEFT JOIN owners o ON o.user_id = a.user_id
                     WHERE a.status = 'interview' AND a.interview_at >= NOW()
                  ORDER BY a.interview_at LIMIT 4")->fetchAll();

/* Tugasan semakan: [ikon, gaya, tajuk, keterangan, pautan, bilangan] — hanya yang ada kerja */
$tugasan = array_filter([
    ['bi-hourglass-split', 'background:#FDF5DC;color:#8A6A00', 'Semak permohonan baharu', sprintf(t('%d menunggu semakan'), $r['baharu']), 'permohonan.php?tab=baharu', $r['baharu']],
    ['bi-calendar-x', 'background:#FDECEE;color:#D92732', 'Rekod keputusan temu duga', sprintf(t('%d temu duga telah berlangsung'), $r['temu_lepas']), 'permohonan.php?tab=proses', $r['temu_lepas']],
    ['bi-check2-square', '', 'Tetapkan temu duga atau keputusan', sprintf(t('%d permohonan diterima untuk proses'), $r['diterima']), 'permohonan.php?tab=proses', $r['diterima']],
    ['bi-calendar-event', '', 'Temu duga akan datang', sprintf(t('%d dijadualkan'), $r['temu_akan']), 'permohonan.php?tab=proses', $r['temu_akan']],
], fn($x) => $x[5] > 0);
?>

<div class="stat-grid stat-grid-5">
    <?= stat_card('Jumlah Permohonan', number_format($r['jumlah']), 'bi-folder2-open', sprintf(t('%d diterima hari ini'), $r['hari_ini'])) ?>
    <?= stat_card('Menunggu Semakan', number_format($r['baharu']), 'bi-hourglass-split', t('Perlu disemak'), 'yellow') ?>
    <?= stat_card('Dalam Proses', number_format($r['proses']), 'bi-arrow-repeat', t('Diterima / temu duga')) ?>
    <?= stat_card('Lulus', number_format($r['lulus']), 'bi-check-circle', t('Keputusan lulus'), 'green') ?>
    <?= stat_card('Tidak Lulus', number_format($r['tidak_lulus'] + $r['ditolak']), 'bi-x-circle', sprintf(t('Termasuk %d ditolak semasa semakan'), $r['ditolak']), 'red') ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card-mbas">
            <div class="card-head">
                <div><h2><i class="bi bi-clock-history"></i> <?= e(t('Permohonan Terkini')) ?></h2><div class="sub"><?= e(t('Permohonan sewaan Rumah Kedai yang terbaru')) ?></div></div>
                <a href="permohonan.php" class="btn btn-light-mbas btn-sm"><?= e(t('Lihat Semua')) ?> <i class="bi bi-arrow-right"></i></a>
            </div>
            <?php if (!$terkini): ?>
                <div class="empty-state"><i class="bi bi-clipboard"></i><p class="mb-0"><?= e(t('Belum ada permohonan diterima.')) ?></p></div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-mbas mb-0">
                    <thead><tr>
                        <th><?= e(t('No. Rujukan')) ?></th><th><?= e(t('Pemohon')) ?> / <?= e(t('Lokasi Rumah Kedai')) ?></th>
                        <th><?= e(t('Status')) ?></th><th class="text-end"><?= e(t('Tindakan')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($terkini as $a): ?>
                        <tr>
                            <td><span class="mono"><?= e($a['ref_no']) ?></span><div class="cell-sub"><?= e($tarikh($a['created_at'])) ?></div></td>
                            <td><span class="fw-semibold" data-no-i18n><?= e($a['pemohon']) ?></span>
                                <div class="cell-sub"><i class="bi bi-geo-alt"></i> <?= $a['location'] !== null ? e($a['location']) . ' · ' . e($a['lot_no']) : '—' ?></div></td>
                            <td><?= permohonan_badge($a['status']) ?></td>
                            <td class="text-end"><a href="permohonan.php?id=<?= (int)$a['id'] ?>" class="btn <?= $a['status'] === 'submitted' ? 'btn-mbas' : 'btn-outline-mbas' ?> btn-sm text-nowrap"><i class="bi <?= $a['status'] === 'submitted' ? 'bi-clipboard-check' : 'bi-eye' ?>"></i> <?= e(t($a['status'] === 'submitted' ? 'Semak' : 'Lihat')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-list-check"></i> <?= e(t('Tugasan Semakan')) ?></h2><div class="sub"><?= e(t('Disusun mengikut keutamaan')) ?></div></div></div>
            <?php if (!$tugasan): ?>
                <div class="list-row"><div class="grow text-muted small"><i class="bi bi-check2-circle text-success"></i> <?= e(t('Tiada tugasan semakan buat masa ini.')) ?></div></div>
            <?php else: foreach ($tugasan as [$ic, $st, $tt, $m, $href, $n]): ?>
                <a href="<?= e($href) ?>" class="list-row text-decoration-none" style="color:inherit">
                    <span class="stat-icon" style="width:40px;height:40px;font-size:1rem;<?= $st ?>"><i class="bi <?= $ic ?>"></i></span>
                    <div class="grow"><div class="title"><?= e(t($tt)) ?></div><div class="meta"><?= e($m) ?></div></div>
                    <span class="pa-count<?= $ic === 'bi-hourglass-split' ? ' gold' : '' ?>"><?= (int)$n ?></span>
                    <span class="btn-icon"><i class="bi bi-chevron-right"></i></span>
                </a>
            <?php endforeach; endif; ?>
        </div>

        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2><i class="bi bi-calendar-event"></i> <?= e(t('Temu Duga Akan Datang')) ?></h2></div></div>
            <?php if (!$temuduga): ?>
                <div class="list-row"><div class="grow text-muted small"><i class="bi bi-calendar2-check"></i> <?= e(t('Tiada temu duga dijadualkan.')) ?></div></div>
            <?php else: foreach ($temuduga as $tdg): ?>
                <a href="permohonan.php?id=<?= (int)$tdg['id'] ?>" class="list-row text-decoration-none" style="color:inherit">
                    <span class="pa-date"><b><?= e(strtoupper(date('M', strtotime($tdg['interview_at'])))) ?></b><span><?= date('d', strtotime($tdg['interview_at'])) ?></span></span>
                    <div class="grow"><div class="title" data-no-i18n><?= e($tdg['pemohon']) ?></div><div class="meta"><span class="mono"><?= e($tdg['ref_no']) ?></span> · <?= e($tarikh($tdg['interview_at'], true)) ?></div></div>
                </a>
            <?php endforeach; endif; ?>
        </div>

        <div class="alert-mbas">
            <i class="bi bi-info-circle"></i>
            <div><?= e(t('Bayaran sewa dan deposit diuruskan di kaunter MBAS selepas permohonan diluluskan. Tiada bayaran dalam talian.')) ?></div>
        </div>
    </div>
</div>
