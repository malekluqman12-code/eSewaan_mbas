<?php
/**
 * Dashboard Admin MBAS (dimuat oleh dashboard.php).
 * Setiap widget hanya dipapar jika Admin mempunyai kebenaran modul berkaitan.
 */
$myMods = array_values(array_filter(array_keys($MODULES), 'can'));

$stats = [
    'pengesahan' => ['Bukti Bayaran Untuk Disemak', '5', 'bi-patch-check', 'Dimuat naik oleh pemilik premis', 'yellow'],
    'pembayaran' => ['Kutipan Hari Ini', 'RM 3,280', 'bi-cash-stack', '11 transaksi', 'blue'],
    'tunggakan'  => ['Notis Tunggakan Perlu Dihantar', '23', 'bi-envelope-exclamation', 'Tunggakan melebihi 3 bulan', 'red'],
    'sewaan'     => ['Permohonan Sewaan Baharu', '8', 'bi-file-earmark-plus', 'Menunggu semakan', 'blue'],
    'premis'     => ['Premis Kosong', '104', 'bi-house-dash', 'Sedia untuk ditawarkan', 'blue'],
    'pemilik'    => ['Pemilik Berdaftar', '982', 'bi-people', '142 dengan tunggakan', 'blue'],
    'sejarah'    => ['Transaksi Bulan Ini', '1,024', 'bi-clock-history', 'RM 412,560 dikutip', 'blue'],
];
$tasks = [
    'tunggakan'  => ['bi-envelope-exclamation', 'background:#FDECEE;color:#D92732', 'Hantar Notis 2 tunggakan', '23 akaun > 3 bulan', 'tunggakan.php'],
    'pengesahan' => ['bi-patch-check', 'background:#FDF5DC;color:#8A6A00', 'Sahkan bukti bayaran', '5 menunggu', 'pengesahan.php'],
    'sewaan'     => ['bi-hourglass-split', '', 'Proses pembaharuan perjanjian', '17 tamat dalam 30 hari', 'sewaan.php'],
    'premis'     => ['bi-house-dash', '', 'Tawarkan premis kosong', '104 premis', 'premis.php'],
];
$bukti = [
    ['Butik Aisyah Collection', 'AK-100325', 'Dis 2026', 520, 'Pindahan Bank', '10/12/2026 09:14'],
    ['Kedai Kasut Hafiz', 'AK-100402', 'Nov – Dis 2026', 900, 'DuitNow QR', '10/12/2026 08:51'],
    ['Gerai Buah Pak Din', 'AK-100511', 'Okt 2026', 180, 'Pindahan Bank', '09/12/2026 17:20'],
];
$kaunter = [
    ['RS-2026-01283', 'Restoran Nasi Kandar Salmah', 680, '15:10'],
    ['RS-2026-01281', 'Kedai Gunting Rambut Ali', 90, '09:30'],
];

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

<?php $myStats = array_intersect_key($stats, array_flip($myMods)); if ($myStats): ?>
<div class="stat-grid">
    <?php foreach ($myStats as [$l, $v, $i, $n, $a]) echo stat_card($l, $v, $i, $n, $a); ?>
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
            <?php foreach ($bukti as [$biz, $ak, $bln, $amt, $kaedah, $masa]): ?>
                <div class="list-row">
                    <span class="proof-thumb"><i class="bi bi-file-earmark-image"></i></span>
                    <div class="grow">
                        <div class="title"><?= e($biz) ?> <span class="mono small text-mbas ms-1"><?= $ak ?></span></div>
                        <div class="meta"><?= e($bln) ?> · <?= e($kaedah) ?> · <?= $masa ?></div>
                    </div>
                    <strong class="me-2"><?= rm($amt) ?></strong>
                    <a href="pengesahan.php" class="btn btn-mbas btn-sm">Semak</a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (can('pembayaran')): ?>
        <div class="card-mbas <?= can('pengesahan') ? 'mt-4' : '' ?>">
            <div class="card-head"><div><h2>Kutipan Kaunter Hari Ini</h2><div class="sub">Transaksi yang direkodkan</div></div></div>
            <div class="table-responsive">
                <table class="table table-mbas">
                    <thead><tr><th>No. Resit</th><th>Premis</th><th>Masa</th><th class="text-end">Amaun</th></tr></thead>
                    <tbody>
                    <?php foreach ($kaunter as [$no, $biz, $amt, $t]): ?>
                        <tr><td><a href="resit.php" class="mono"><?= $no ?></a></td><td class="cell-main"><?= e($biz) ?></td><td class="text-muted"><?= $t ?></td><td class="text-end fw-bold"><?= rm($amt) ?></td></tr>
                    <?php endforeach; ?>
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
        <?php $myTasks = array_intersect_key($tasks, array_flip($myMods)); if ($myTasks): ?>
        <div class="card-mbas mb-4">
            <div class="card-head"><div><h2>Senarai Tugasan</h2><div class="sub">Disusun mengikut keutamaan</div></div></div>
            <?php foreach ($myTasks as [$ic, $st, $t, $m, $href]): ?>
                <div class="list-row">
                    <span class="stat-icon" style="width:40px;height:40px;font-size:1rem;<?= $st ?>"><i class="bi <?= $ic ?>"></i></span>
                    <div class="grow"><div class="title"><?= e($t) ?></div><div class="meta"><?= e($m) ?></div></div>
                    <a href="<?= $href ?>" class="btn-icon"><i class="bi bi-chevron-right"></i></a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (can_any(['pembayaran', 'sejarah', 'laporan'])): ?>
        <div class="card-mbas mb-4">
            <div class="card-body-mbas">
                <div class="d-flex justify-content-between small mb-2"><span class="fw-bold">Sasaran Kutipan Disember</span><span class="text-mbas fw-bold">82.7%</span></div>
                <div class="progress mb-2"><div class="progress-bar" style="width:82.7%"></div></div>
                <div class="small text-muted">RM 412,560 daripada RM 498,900</div>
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
