<?php
$PAGE = 'tunggakan'; $TITLE = 'Tunggakan';
require __DIR__ . '/includes/header.php';

$rows = [
    ['AK-100340', 'Warung Kopi Mak Long', 'Rohani binti Said', 'Gerai 07, Medan Selera Stadium', 5, 1100, 'Notis 2', 'Kritikal'],
    ['AK-100331', 'Kedai Gunting Rambut Ali', 'Ali bin Osman', 'Gerai 18, Pasar Besar', 4, 630, 'Notis 2', 'Kritikal'],
    ['AK-100402', 'Kedai Kasut Hafiz', 'Hafiz bin Rahman', 'Lot G-31, Pekan Rabu', 2, 900, 'Notis 1', 'Tunggakan'],
    ['AK-100325', 'Butik Aisyah Collection', 'Nur Aisyah binti Hamid', 'Lot F-05, Pekan Rabu', 1, 520, '—', 'Belum Bayar'],
    ['AK-100511', 'Gerai Buah Pak Din', 'Zainuddin bin Abu', 'Gerai 42, Pasar Besar', 3, 540, 'Notis 1', 'Tunggakan'],
];
?>

<?php page_header('Tunggakan', 'Akaun sewaan yang mempunyai baki tertunggak.',
    '<button class="btn btn-outline-mbas"><i class="bi bi-file-earmark-pdf"></i> Senarai Tunggakan</button>'
  . '<button class="btn btn-mbas"><i class="bi bi-send"></i> Hantar Notis Peringatan</button>'); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Tunggakan', 'RM 86,340', 'bi-cash-coin', '', 'red') ?>
    <?= stat_card('Akaun Tertunggak', '142', 'bi-people') ?>
    <?= stat_card('Melebihi 3 Bulan', '23', 'bi-exclamation-octagon', 'Perlu tindakan penguatkuasaan', 'red') ?>
    <?= stat_card('Kutipan Tunggakan (Dis)', 'RM 12,480', 'bi-arrow-repeat', '<span class="trend-up"><i class="bi bi-arrow-up-short"></i>8%</span> bulan ini') ?>
</div>

<div class="alert-mbas warn mb-4">
    <i class="bi bi-info-circle-fill"></i>
    <div>Akaun dengan tunggakan melebihi <strong>3 bulan</strong> akan dirujuk kepada Jabatan Penguatkuasaan mengikut prosedur MBAS.</div>
</div>

<div class="card-mbas">
    <?= filter_bar('Cari no. akaun, pemilik atau premis...', ['Tempoh Tunggakan' => ['1 bulan', '2 – 3 bulan', '> 3 bulan'], 'Status Notis' => ['Belum dihantar', 'Notis 1', 'Notis 2', 'Notis Akhir']]) ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th><input type="checkbox" class="form-check-input"></th><th>No. Akaun</th><th>Perniagaan / Pemilik</th><th>Premis</th><th class="text-center">Bulan</th><th class="text-end">Baki</th><th>Notis</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$ak, $biz, $pem, $prem, $bln, $baki, $notis, $st]): ?>
                <tr>
                    <td><input type="checkbox" class="form-check-input"></td>
                    <td class="mono"><?= $ak ?></td>
                    <td><div class="cell-main"><?= e($biz) ?></div><div class="cell-sub"><?= e($pem) ?></div></td>
                    <td><?= e($prem) ?></td>
                    <td class="text-center fw-bold <?= $bln > 3 ? 'text-danger' : '' ?>"><?= $bln ?></td>
                    <td class="text-end fw-bold"><?= rm($baki) ?></td>
                    <td class="small"><?= e($notis) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td><div class="row-actions">
                        <button class="btn-icon" title="Lihat penyata"><i class="bi bi-file-text"></i></button>
                        <button class="btn-icon" title="Hantar notis"><i class="bi bi-envelope"></i></button>
                        <button class="btn-icon" title="Terima bayaran"><i class="bi bi-cash"></i></button>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '142') ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
