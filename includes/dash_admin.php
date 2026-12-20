<?php
/**
 * Dashboard Admin MBAS (dimuat oleh dashboard.php).
 * Setiap widget hanya dipapar jika Admin mempunyai kebenaran modul berkaitan.
 * Semua angka dibaca daripada pangkalan data (SELECT sahaja) — lihat includes/dash_data.php.
 */
$myMods = array_values(array_filter(array_keys($MODULES), 'can'));
$today = date('Y-m-d'); $tomorrow = date('Y-m-d', strtotime('+1 day'));
$monthStart = date('Y-m-01'); $nextMonth = date('Y-m-01', strtotime('+1 month', strtotime($monthStart)));

$stats = []; $tasks = [];
$pr = can_any(['premis']) ? dash_premis() : null;
$sw = can('sewaan') ? dash_sewaan() : null;

if (can('pengesahan')) {
    $nReview = (int)db_value("SELECT COUNT(*) FROM payments WHERE status IN ('pending', 'under_review')");
    $stats['pengesahan'] = ['Bukti Bayaran Untuk Disemak', dash_num($nReview), 'bi-patch-check', 'Dimuat naik oleh pemilik premis', 'yellow'];
    $tasks['pengesahan'] = ['bi-patch-check', 'background:#FDF5DC;color:#8A6A00', 'Sahkan bukti bayaran', $nReview . ' menunggu', 'pengesahan.php'];
}
if (can('pembayaran')) {
    $kHari = dash_kutipan($today, $tomorrow);
    $stats['pembayaran'] = ['Kutipan Hari Ini', rm($kHari['amount']), 'bi-cash-stack', dash_num($kHari['n']) . ' transaksi', 'blue'];
}
if (can('tunggakan')) {
    $tg3 = dash_tunggakan(3);
    $stats['tunggakan'] = ['Notis Tunggakan Perlu Dihantar', dash_num($tg3['accounts']), 'bi-envelope-exclamation', 'Tunggakan melebihi 3 bulan', 'red'];
    $tasks['tunggakan'] = ['bi-envelope-exclamation', 'background:#FDECEE;color:#D92732', 'Hantar notis tunggakan', $tg3['accounts'] . ' akaun > 3 bulan', 'tunggakan.php'];
}
if ($sw) {
    $stats['sewaan'] = ['Permohonan Sewaan Baharu', dash_num($sw['pending']), 'bi-file-earmark-plus', 'Menunggu semakan', 'blue'];
    $tasks['sewaan'] = ['bi-hourglass-split', '', 'Proses pembaharuan perjanjian', $sw['expiring'] . ' tamat dalam ' . DASH_HAMPIR_HARI . ' hari', 'sewaan.php?tab=hampir'];
}
if ($pr) {
    $stats['premis'] = ['Premis Kosong', dash_num($pr['vacant']), 'bi-house-dash', 'Sedia untuk ditawarkan', 'blue'];
    $tasks['premis'] = ['bi-house-dash', '', 'Tawarkan premis kosong', $pr['vacant'] . ' premis', 'premis.php?status=vacant'];
}
if (can('pemilik')) {
    // Sama seperti senarai Pengurusan Pemilik: pemohon portal yang belum diluluskan & tiada sewaan tidak dikira.
    $o = db_row("SELECT COUNT(*) AS n,
                        SUM(EXISTS (SELECT 1 FROM rental_bills b JOIN rentals r ON r.id = b.rental_id
                                     WHERE r.owner_id = o.id AND b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE())) AS arrears
                   FROM owners o LEFT JOIN users u ON u.id = o.user_id
                  WHERE NOT (u.status IS NOT NULL AND u.status IN ('pending_otp', 'pending_approval', 'rejected')
                             AND NOT EXISTS (SELECT 1 FROM rentals r WHERE r.owner_id = o.id))");
    $stats['pemilik'] = ['Pemilik Berdaftar', dash_num($o['n']), 'bi-people', dash_num($o['arrears']) . ' dengan tunggakan', 'blue'];
}
if (can('sejarah')) {
    $kBulan = dash_kutipan($monthStart, $nextMonth);
    $stats['sejarah'] = ['Transaksi Bulan Ini', dash_num($kBulan['n']), 'bi-clock-history', rm($kBulan['amount']) . ' dikutip', 'blue'];
}
// Susunan paparan kekal seperti asal
$stats = array_merge(array_intersect_key(array_flip(['pengesahan', 'pembayaran', 'tunggakan', 'sewaan', 'premis', 'pemilik', 'sejarah']), $stats), $stats);
$tasks = array_merge(array_intersect_key(array_flip(['tunggakan', 'pengesahan', 'sewaan', 'premis']), $tasks), $tasks);

$bukti   = can('pengesahan') ? dash_bayaran_terkini(3, null, ['pending', 'under_review']) : [];
$kaunter = can('pembayaran') ? dash_bayaran_terkini(10, null, [], true) : [];
if (can_any(['pembayaran', 'sejarah', 'laporan'])) {
    $pNow = dash_prestasi(1)[0];   // bil bulan semasa: dikeluarkan vs dijelaskan
}

$actions = '';
if (can('pengesahan')) $actions .= '<a href="pengesahan.php" class="btn btn-outline-mbas"><i class="bi bi-patch-check"></i> Sahkan Bayaran</a>';
if (can('pembayaran')) $actions .= '<a href="pembayaran.php" class="btn btn-mbas"><i class="bi bi-cash"></i> Terima Bayaran Kaunter</a>';
?>

<?php page_header('Selamat datang, ' . $USER['name'], 'Ringkasan modul yang diberikan kepada anda, ' . date('d/m/Y') . '.', $actions); ?>

<?php if (!$myMods): ?>
    <div class="card-mbas">
        <div class="empty-state">
            <i class="bi bi-shield-lock"></i>
            <h2 class="h5 fw-bold mt-3" style="color:var(--mbas-text)">Tiada modul diberikan</h2>
            <p class="mb-0">Akaun anda belum diberikan kebenaran untuk sebarang modul.<br>Sila hubungi Super Admin untuk mendapatkan capaian.</p>
        </div>
    </div>
<?php else: ?>

<?php if ($stats): ?>
<div class="stat-grid">
    <?php foreach ($stats as [$l, $v, $i, $n, $a]) echo stat_card($l, $v, $i, $n, $a); ?>
</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-8">
        <?php if (can('pengesahan')): ?>
        <div class="card-mbas">
            <div class="card-head">
                <div><h2>Bukti Bayaran Menunggu Pengesahan</h2><div class="sub">Sahkan supaya resit rasmi dikeluarkan kepada pemilik</div></div>
                <a href="pengesahan.php" class="btn btn-light-mbas btn-sm">Lihat Semua <i class="bi bi-arrow-right"></i></a>
            </div>
            <?php foreach ($bukti as $py): ?>
                <div class="list-row">
                    <span class="proof-thumb"><i class="bi bi-file-earmark-image"></i></span>
                    <div class="grow">
                        <div class="title"><?= e($py['business_name']) ?> <span class="mono small text-mbas ms-1"><?= e($py['account_no']) ?></span></div>
                        <div class="meta"><?= e(dash_bil_label($py['bill_months'])) ?> · <?= e(dash_pay_method($py)) ?> · <?= e(date('d/m/Y H:i', strtotime($py['created_at']))) ?></div>
                    </div>
                    <strong class="me-2"><?= rm($py['amount']) ?></strong>
                    <a href="pengesahan.php" class="btn btn-mbas btn-sm">Semak</a>
                </div>
            <?php endforeach; ?>
            <?php if (!$bukti): ?>
                <div class="list-row"><div class="grow text-muted small">Tiada bukti bayaran menunggu pengesahan.</div></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (can('pembayaran')): ?>
        <div class="card-mbas <?= can('pengesahan') ? 'mt-4' : '' ?>">
            <div class="card-head"><div><h2>Kutipan Kaunter Hari Ini</h2><div class="sub">Transaksi yang direkodkan</div></div></div>
            <div class="table-responsive">
                <table class="table table-mbas">
                    <thead><tr><th>No. Resit</th><th>Premis</th><th>Masa</th><th class="text-end">Amaun</th></tr></thead>
                    <tbody>
                    <?php foreach ($kaunter as $py): ?>
                        <tr><td><span class="mono"><?= e(dash_pay_label($py)) ?></span></td><td class="cell-main"><?= e($py['business_name']) ?></td><td class="text-muted"><?= e(dash_pay_date($py, 'H:i')) ?></td><td class="text-end fw-bold"><?= rm($py['amount']) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$kaunter): ?>
                        <tr class="table-empty"><td colspan="4">Tiada transaksi kaunter hari ini.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="card-mbas <?= can_any(['pengesahan', 'pembayaran']) ? 'mt-4' : '' ?>">
            <div class="card-head"><div><h2>Modul Saya</h2><div class="sub">Modul yang dibenarkan oleh Super Admin</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <?php foreach ($myMods as $k): [$label, $icon, $file, , $desc] = $MODULES[$k]; ?>
                        <div class="col-sm-6 col-lg-4">
                            <a href="<?= $file ?>" class="mod-tile">
                                <span class="stat-icon"><i class="bi <?= $icon ?>"></i></span>
                                <span><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></span>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <?php if ($tasks): ?>
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2>Senarai Tugasan</h2><div class="sub">Disusun mengikut keutamaan</div></div></div>
            <?php foreach ($tasks as [$ic, $st, $t, $m, $href]): ?>
                <div class="list-row">
                    <span class="stat-icon" style="width:40px;height:40px;font-size:1rem;<?= $st ?>"><i class="bi <?= $ic ?>"></i></span>
                    <div class="grow"><div class="title"><?= e($t) ?></div><div class="meta"><?= e($m) ?></div></div>
                    <a href="<?= e($href) ?>" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (isset($pNow)): $pPct = dash_pct($pNow['paid'], $pNow['billed']); ?>
        <div class="card-mbas mb-4">
            <div class="card-body-mbas">
                <div class="d-flex justify-content-between small mb-2"><span class="fw-bold">Kutipan Bil <?= e(dash_bulan(time())) ?></span><span class="text-mbas fw-bold"><?= $pPct ?>%</span></div>
                <div class="progress mb-2"><div class="progress-bar" style="width:<?= $pPct ?>%"></div></div>
                <div class="small text-muted"><?= $pNow['billed'] > 0 ? rm($pNow['paid']) . ' daripada ' . rm($pNow['billed']) : 'Tiada bil dikeluarkan bagi bulan ini.' ?></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="alert-mbas">
            <i class="bi bi-shield-check"></i>
            <div>Anda mempunyai capaian kepada <strong><?= count($myMods) ?></strong> daripada <?= count($MODULES) ?> modul. Perlukan capaian tambahan? Hubungi Super Admin.</div>
        </div>
    </div>
</div>
<?php endif; ?>
