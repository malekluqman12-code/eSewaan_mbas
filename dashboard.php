<?php
$PAGE = 'dashboard'; $TITLE = 'Dashboard'; $CRUMB = 'Dashboard';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF);
require_once __DIR__ . '/includes/notif.php';
// Peringatan sewaan hampir tamat (sekali bagi setiap perjanjian; hanya jika tetapan notif_auto aktif)
notif_rental_expiring();
// Penyelarasan berkala status premis (hanya jika tetapan premis_sync_auto aktif)
require_once __DIR__ . '/includes/premis_status.php';
premis_sync_all();
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/dash_data.php';

// Admin MBAS: dashboard permohonan sewaan Rumah Kedai (skop baharu; dash_admin.php lama tidak digunakan lagi)
if (is_role('admin')) {
    require __DIR__ . '/includes/dash_permohonan.php';
    require __DIR__ . '/includes/footer.php';
    return;
}

// ---------------- Dashboard Super Admin ----------------
// Semua angka dibaca daripada pangkalan data (SELECT sahaja) — lihat includes/dash_data.php.
$allUsers = users_load();
$cnt = ['admin' => 0, 'dijemput' => 0, 'pemilik' => 0];
foreach ($allUsers as $u) {
    if ($u['role'] === 'admin') $u['status'] === 'Dijemput' ? $cnt['dijemput']++ : $cnt['admin']++;
    if ($u['role'] === 'pemilik' && $u['status_code'] === 'active') $cnt['pemilik']++;   // akaun portal yang telah diluluskan
}
$pr = dash_premis();
$sw = dash_sewaan();
$tg = dash_tunggakan();
$monthStart = date('Y-m-01');
$kutipNow  = dash_kutipan($monthStart, date('Y-m-01', strtotime('+1 month', strtotime($monthStart))));
$kutipPrev = dash_kutipan(date('Y-m-01', strtotime('-1 month', strtotime($monthStart))), $monthStart);
$prestasi  = dash_prestasi(6);
$maxBilled = max(1, max(array_column($prestasi, 'billed')));
$terkini   = dash_bayaran_terkini(5);

$pctRented = dash_pct($pr['rented'], $pr['total']);
$pctVacant = dash_pct($pr['vacant'], $pr['total']);
$pctMaint  = dash_pct($pr['maintenance'], $pr['total']);
$s1 = $pctRented; $s2 = $s1 + $pctVacant; $s3 = $s2 + $pctMaint;

if ($kutipPrev['amount'] > 0) {
    $chg = round(($kutipNow['amount'] - $kutipPrev['amount']) / $kutipPrev['amount'] * 100, 1);
    $kutipNote = '<span class="' . ($chg >= 0 ? 'trend-up' : 'trend-down') . '"><i class="bi bi-arrow-' . ($chg >= 0 ? 'up' : 'down') . '-short"></i>'
               . abs($chg) . '%</span> berbanding bulan lepas';
} else {
    $kutipNote = dash_num($kutipNow['n']) . ' transaksi';
}
$premisNote = $pr['new_year'] > 0
    ? '<span class="trend-up"><i class="bi bi-arrow-up-short"></i>' . dash_num($pr['new_year']) . '</span> premis baharu tahun ini'
    : 'Tiada premis baharu tahun ini';
$tungNote = $tg['accounts'] > 0 ? '<span class="trend-down">' . dash_num($tg['accounts']) . '</span> akaun tertunggak' : 'Tiada akaun tertunggak';
?>

<?php page_header('Selamat datang, ' . $USER['name'], 'Gambaran keseluruhan sistem eSewaan MBAS bagi bulan ' . dash_bulan(time()) . '.',
    '<a href="pengguna.php#jemput" class="btn btn-outline-mbas"><i class="bi bi-person-plus"></i> Jemput Admin</a>'
  . '<a href="laporan.php" class="btn btn-mbas"><i class="bi bi-bar-chart-line"></i> Laporan</a>'); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Premis', dash_num($pr['total']), 'bi-shop', $premisNote) ?>
    <?= stat_card('Premis Disewa', dash_num($pr['rented']), 'bi-house-check', $pctRented . '% kadar penghunian') ?>
    <?= stat_card('Kutipan Bulan Ini', rm($kutipNow['amount']), 'bi-cash-stack', $kutipNote, 'yellow') ?>
    <?= stat_card('Jumlah Tunggakan', rm($tg['amount']), 'bi-exclamation-triangle', $tungNote, 'red') ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card-mbas h-100">
            <div class="card-head">
                <div><h2>Prestasi Kutipan Sewa</h2><div class="sub">Kutipan berbanding bil dikeluarkan (6 bulan)</div></div>
                <div class="legend"><span class="l-primary">Kutipan</span><span class="l-light">Bil Dikeluarkan</span></div>
            </div>
            <div class="card-body-mbas">
                <div class="bar-chart">
                    <?php foreach ($prestasi as $m): $b = DASH_BULAN_PENDEK[(int)date('n', strtotime($m['month']))]; ?>
                        <div class="bar-col" title="<?= e($b) ?>: <?= e(rm($m['paid'])) ?> daripada <?= e(rm($m['billed'])) ?>">
                            <div class="bar-pair">
                                <div class="bar" style="height:<?= round($m['paid'] / $maxBilled * 100, 1) ?>%"></div>
                                <div class="bar target" style="height:<?= round($m['billed'] / $maxBilled * 100, 1) ?>%"></div>
                            </div>
                            <span class="lbl"><?= e($b) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-mbas h-100">
            <div class="card-head"><div><h2>Status Premis</h2><div class="sub">Mengikut kategori penghunian</div></div></div>
            <div class="card-body-mbas">
                <div class="donut" style="background:conic-gradient(#174A7E 0 <?= $s1 ?>%, #C9DCEF <?= $s1 ?>% <?= $s2 ?>%, #F4C542 <?= $s2 ?>% <?= $s3 ?>%, #E3E8EF <?= $s3 ?>% 100%)">
                    <div class="donut-inner"><div><strong><?= $pctRented ?>%</strong><small>Disewa</small></div></div>
                </div>
                <ul class="list-unstyled mt-4 mb-0 small">
                    <li class="d-flex justify-content-between py-2 border-bottom"><span><span class="swatch me-2" style="background:#174A7E;width:12px;height:12px"></span>Disewa</span><strong><?= dash_num($pr['rented']) ?></strong></li>
                    <li class="d-flex justify-content-between py-2 border-bottom"><span><span class="swatch me-2" style="background:#C9DCEF;width:12px;height:12px"></span>Kosong</span><strong><?= dash_num($pr['vacant']) ?></strong></li>
                    <li class="d-flex justify-content-between py-2<?= $pr['inactive'] ? ' border-bottom' : '' ?>"><span><span class="swatch me-2" style="background:#F4C542;width:12px;height:12px"></span>Dalam Penyelenggaraan</span><strong><?= dash_num($pr['maintenance']) ?></strong></li>
                    <?php if ($pr['inactive']): ?>
                    <li class="d-flex justify-content-between py-2"><span><span class="swatch me-2" style="background:#E3E8EF;width:12px;height:12px"></span>Tidak Aktif</span><strong><?= dash_num($pr['inactive']) ?></strong></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-xl-8">
        <div class="card-mbas">
            <div class="card-head">
                <div><h2>Transaksi Terkini</h2><div class="sub">Pembayaran sewa yang diterima</div></div>
                <a href="sejarah.php" class="btn btn-light-mbas btn-sm">Lihat Semua <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-mbas">
                    <thead><tr><th>No. Resit</th><th>Premis</th><th class="text-end">Amaun</th><th>Status</th><th>Tarikh</th></tr></thead>
                    <tbody>
                    <?php foreach ($terkini as $py): ?>
                        <tr>
                            <td><span class="mono"><?= e(dash_pay_label($py)) ?></span></td>
                            <td><div class="cell-main"><?= e($py['business_name']) ?></div><div class="cell-sub"><?= e($py['lot_no'] . ', ' . $py['location']) ?></div></td>
                            <td class="text-end fw-bold"><?= rm($py['amount']) ?></td>
                            <td><?= status_badge(DASH_PAY_STATUS[$py['status']] ?? $py['status']) ?></td>
                            <td class="text-muted"><?= dash_pay_date($py) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$terkini): ?>
                        <tr class="table-empty"><td colspan="5">Tiada transaksi direkodkan.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Perlu Tindakan</h2><div class="sub">Isu yang memerlukan perhatian</div></div></div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem;background:#FDECEE;color:#D92732"><i class="bi bi-exclamation-octagon"></i></span>
                <div class="grow"><div class="title"><?= dash_num($tg['accounts']) ?> akaun tertunggak</div><div class="meta">Jumlah baki <?= rm($tg['amount']) ?></div></div>
                <a href="tunggakan.php" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem;background:#FDF5DC;color:#8A6A00"><i class="bi bi-hourglass-split"></i></span>
                <div class="grow"><div class="title"><?= dash_num($sw['expiring']) ?> perjanjian hampir tamat</div><div class="meta">Tamat dalam tempoh <?= DASH_HAMPIR_HARI ?> hari</div></div>
                <a href="sewaan.php?tab=hampir" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem"><i class="bi bi-file-earmark-plus"></i></span>
                <div class="grow"><div class="title"><?= dash_num($sw['pending']) ?> permohonan sewaan baharu</div><div class="meta">Menunggu semakan admin</div></div>
                <a href="sewaan.php?tab=baharu" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem"><i class="bi bi-geo-alt"></i></span>
                <div class="grow"><div class="title"><?= dash_num($pr['vacant']) ?> premis kosong</div><div class="meta">Sedia untuk ditawarkan</div></div>
                <a href="premis.php?status=vacant" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
        </div>

        <!-- Khusus Super Admin: ringkasan akaun -->
        <div class="card-mbas mt-4">
            <div class="card-head"><div><h2>Akaun Sistem</h2><div class="sub">Admin &amp; pemilik berdaftar</div></div>
                <a href="pengguna.php" class="btn btn-light-mbas btn-sm">Urus Admin</a></div>
            <div class="list-row"><span class="role-tag role-tag-admin">Admin</span><div class="grow small">Admin aktif</div><strong><?= $cnt['admin'] ?></strong></div>
            <div class="list-row"><span class="role-tag role-tag-admin" style="background:#FDF5DC;color:#7a5d00">Jemputan</span><div class="grow small">Menunggu pengaktifan</div><strong><?= $cnt['dijemput'] ?></strong></div>
            <div class="list-row"><span class="role-tag role-tag-pemilik">Pemilik</span><div class="grow small">Pemilik Premis (portal)</div><strong><?= $cnt['pemilik'] ?></strong></div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
