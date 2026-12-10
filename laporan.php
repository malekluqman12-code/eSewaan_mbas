<?php
$PAGE = 'laporan'; $TITLE = 'Laporan';
require __DIR__ . '/includes/header.php';

$jenis = [
    ['bi-cash-stack', 'Laporan Kutipan Sewa', 'Ringkasan kutipan mengikut bulan & lokasi'],
    ['bi-exclamation-triangle', 'Laporan Tunggakan', 'Senarai akaun tertunggak & umur hutang'],
    ['bi-shop', 'Laporan Penghunian Premis', 'Status disewa / kosong mengikut lokasi'],
    ['bi-file-earmark-text', 'Laporan Perjanjian Sewaan', 'Perjanjian aktif, tamat & pembaharuan'],
];
$ringkasan = [
    ['Pekan Rabu', 171, 76950, 71200, 5750],
    ['Medan Selera Stadium', 58, 22040, 19380, 2660],
    ['Pasar Besar Alor Setar', 389, 70020, 58410, 11610],
    ['Dataran Bandar', 24, 3600, 3150, 450],
    ['Kompleks Niaga Anak Bukit', 97, 38800, 33900, 4900],
];
?>

<?php page_header('Laporan', 'Jana dan cetak laporan rasmi sistem eSewaan MBAS.'); ?>

<div class="row g-4 mb-4">
    <?php foreach ($jenis as $i => [$icon, $t, $d]): ?>
        <div class="col-sm-6 col-xl-3">
            <a href="#" class="stat-card h-100 text-decoration-none <?= $i === 0 ? 'accent-blue' : '' ?>" style="color:inherit">
                <div class="stat-icon"><i class="bi <?= $icon ?>"></i></div>
                <div><div class="fw-bold"><?= e($t) ?></div><div class="stat-note mt-1"><?= e($d) ?></div></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="card-mbas mb-4 no-print">
    <div class="card-head"><div><h2>Parameter Laporan</h2><div class="sub">Pilih tempoh dan skop laporan</div></div></div>
    <div class="card-body-mbas">
        <div class="row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label">Jenis Laporan</label><select class="form-select"><?php foreach ($jenis as [, $t]) echo '<option>' . e($t) . '</option>'; ?></select></div>
            <div class="col-md-2"><label class="form-label">Dari</label><input type="month" class="form-control" value="2026-12"></div>
            <div class="col-md-2"><label class="form-label">Hingga</label><input type="month" class="form-control" value="2026-12"></div>
            <div class="col-md-2"><label class="form-label">Lokasi</label><select class="form-select"><option>Semua Lokasi</option></select></div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-mbas flex-fill"><i class="bi bi-play-fill"></i> Jana</button>
                <button class="btn btn-outline-mbas" onclick="window.print()" title="Cetak"><i class="bi bi-printer"></i></button>
                <button class="btn btn-outline-mbas" title="PDF"><i class="bi bi-file-earmark-pdf"></i></button>
            </div>
        </div>
    </div>
</div>

<!-- Pratonton laporan rasmi -->
<div class="doc" style="max-width:100%">
    <div class="doc-header">
        <?= mbas_logo('md') ?>
        <div class="doc-org">
            <h2><?= ORG_NAME ?></h2>
            <p>Sistem eSewaan MBAS<br><?= ORG_ADDRESS ?></p>
        </div>
        <div class="doc-title">
            <h3>LAPORAN KUTIPAN SEWA</h3>
            <span>Bagi Bulan Disember 2026</span>
        </div>
    </div>
    <div class="doc-body">
        <div class="table-responsive">
            <table class="table table-mbas">
                <thead><tr><th>Lokasi</th><th class="text-center">Premis Disewa</th><th class="text-end">Bil (RM)</th><th class="text-end">Kutipan (RM)</th><th class="text-end">Tertunggak (RM)</th><th class="text-end">% Kutipan</th></tr></thead>
                <tbody>
                <?php $tb = $tk = $tt = $tp = 0;
                foreach ($ringkasan as [$lok, $p, $bil, $kut, $tgk]):
                    $tb += $bil; $tk += $kut; $tt += $tgk; $tp += $p; ?>
                    <tr>
                        <td class="cell-main"><?= e($lok) ?></td>
                        <td class="text-center"><?= $p ?></td>
                        <td class="text-end"><?= number_format($bil, 2) ?></td>
                        <td class="text-end fw-bold"><?= number_format($kut, 2) ?></td>
                        <td class="text-end"><?= number_format($tgk, 2) ?></td>
                        <td class="text-end"><?= number_format($kut / $bil * 100, 1) ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr style="background:var(--mbas-light)">
                        <th class="py-3 ps-3">JUMLAH</th>
                        <th class="text-center"><?= $tp ?></th>
                        <th class="text-end"><?= number_format($tb, 2) ?></th>
                        <th class="text-end text-mbas"><?= number_format($tk, 2) ?></th>
                        <th class="text-end"><?= number_format($tt, 2) ?></th>
                        <th class="text-end pe-3"><?= number_format($tk / $tb * 100, 1) ?>%</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    <div class="doc-footer">
        <span>Disediakan oleh: Pentadbir Sistem</span>
        <span>Tarikh dijana: <?= date('d/m/Y H:i') ?></span>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
