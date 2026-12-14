<?php
$PAGE = 'dashboard'; $TITLE = 'Dashboard'; $CRUMB = 'Dashboard';
require __DIR__ . '/includes/header.php';

// Admin MBAS: dashboard ikut modul yang dibenarkan oleh Super Admin
if (is_role('admin')) {
    require __DIR__ . '/includes/dash_admin.php';
    require __DIR__ . '/includes/footer.php';
    return;
}

// ---------------- Dashboard Super Admin ----------------
$allUsers = users_load();
$cnt = ['admin' => 0, 'dijemput' => 0, 'pemilik' => 0];
foreach ($allUsers as $u) {
    if ($u['role'] === 'admin') $u['status'] === 'Dijemput' ? $cnt['dijemput']++ : $cnt['admin']++;
    if ($u['role'] === 'pemilik') $cnt['pemilik']++;
}
$kutipan = [['Jul', 82, 95], ['Ogo', 88, 95], ['Sep', 79, 95], ['Okt', 91, 95], ['Nov', 86, 95], ['Dis', 64, 95]];
$terkini = [
    ['RS-2026-01284', 'Kedai Runcit Pak Mat', 'Lot G-12, Pekan Rabu', 450, 'Dibayar', '10/12/2026'],
    ['RS-2026-01283', 'Restoran Nasi Kandar Salmah', 'Lot 3, Medan Selera Stadium', 680, 'Dibayar', '09/12/2026'],
    ['RS-2026-01282', 'Butik Aisyah Collection', 'Lot F-05, Pekan Rabu', 520, 'Menunggu', '09/12/2026'],
    ['RS-2026-01281', 'Kedai Gunting Rambut Ali', 'Gerai 18, Pasar Besar Alor Setar', 180, 'Dibayar', '08/12/2026'],
    ['RS-2026-01280', 'Warung Kopi Mak Long', 'Gerai 07, Medan Selera Stadium', 220, 'Gagal', '08/12/2026'],
];
?>

<?php page_header('Selamat datang, ' . $USER['name'], 'Gambaran keseluruhan sistem eSewaan MBAS bagi bulan Disember 2026.',
    '<a href="pengguna.php#jemput" class="btn btn-outline-mbas"><i class="bi bi-person-plus"></i> Jemput Admin</a>'
  . '<a href="laporan.php" class="btn btn-mbas"><i class="bi bi-bar-chart-line"></i> Laporan</a>'); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Premis', '1,248', 'bi-shop', '<span class="trend-up"><i class="bi bi-arrow-up-short"></i>12</span> premis baharu tahun ini') ?>
    <?= stat_card('Premis Disewa', '1,106', 'bi-house-check', '88.6% kadar penghunian') ?>
    <?= stat_card('Kutipan Bulan Ini', 'RM 412,560', 'bi-cash-stack', '<span class="trend-up"><i class="bi bi-arrow-up-short"></i>4.2%</span> berbanding bulan lepas', 'yellow') ?>
    <?= stat_card('Jumlah Tunggakan', 'RM 86,340', 'bi-exclamation-triangle', '<span class="trend-down">142</span> akaun tertunggak', 'red') ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card-mbas h-100">
            <div class="card-head">
                <div><h2>Prestasi Kutipan Sewa</h2><div class="sub">Peratus kutipan berbanding sasaran (6 bulan)</div></div>
                <div class="legend"><span class="l-primary">Kutipan</span><span class="l-light">Sasaran</span></div>
            </div>
            <div class="card-body-mbas">
                <div class="bar-chart">
                    <?php foreach ($kutipan as [$b, $k, $s]): ?>
                        <div class="bar-col" title="<?= $b ?>: <?= $k ?>% (sasaran <?= $s ?>%)">
                            <div class="bar-pair">
                                <div class="bar" style="height:<?= $k ?>%"></div>
                                <div class="bar target" style="height:<?= $s ?>%"></div>
                            </div>
                            <span class="lbl"><?= $b ?></span>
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
                <div class="donut" style="background:conic-gradient(#2EAD9B 0 88.6%, #DDF7F0 88.6% 97%, #F4C542 97% 100%)">
                    <div class="donut-inner"><div><strong>88.6%</strong><small>Disewa</small></div></div>
                </div>
                <ul class="list-unstyled mt-4 mb-0 small">
                    <li class="d-flex justify-content-between py-2 border-bottom"><span><span class="swatch me-2" style="background:#2EAD9B;width:12px;height:12px"></span>Disewa</span><strong>1,106</strong></li>
                    <li class="d-flex justify-content-between py-2 border-bottom"><span><span class="swatch me-2" style="background:#DDF7F0;border:1px solid #BFE2D8;width:12px;height:12px"></span>Kosong</span><strong>104</strong></li>
                    <li class="d-flex justify-content-between py-2"><span><span class="swatch me-2" style="background:#F4C542;width:12px;height:12px"></span>Dalam Penyelenggaraan</span><strong>38</strong></li>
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
                    <?php foreach ($terkini as [$no, $nama, $lok, $amt, $st, $tkh]): ?>
                        <tr>
                            <td><a href="resit.php" class="mono"><?= $no ?></a></td>
                            <td><div class="cell-main"><?= e($nama) ?></div><div class="cell-sub"><?= e($lok) ?></div></td>
                            <td class="text-end fw-bold"><?= rm($amt) ?></td>
                            <td><?= status_badge($st) ?></td>
                            <td class="text-muted"><?= $tkh ?></td>
                        </tr>
                    <?php endforeach; ?>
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
                <div class="grow"><div class="title">23 akaun tunggakan &gt; 3 bulan</div><div class="meta">Notis peringatan kedua perlu dihantar</div></div>
                <a href="tunggakan.php" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem;background:#FDF5DC;color:#8A6A00"><i class="bi bi-hourglass-split"></i></span>
                <div class="grow"><div class="title">17 perjanjian hampir tamat</div><div class="meta">Tamat dalam tempoh 30 hari</div></div>
                <a href="sewaan.php" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem"><i class="bi bi-file-earmark-plus"></i></span>
                <div class="grow"><div class="title">8 permohonan sewaan baharu</div><div class="meta">Menunggu semakan admin</div></div>
                <a href="sewaan.php" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="list-row">
                <span class="stat-icon" style="width:40px;height:40px;font-size:1rem"><i class="bi bi-geo-alt"></i></span>
                <div class="grow"><div class="title">104 premis kosong</div><div class="meta">Sedia untuk ditawarkan</div></div>
                <a href="premis.php" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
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
