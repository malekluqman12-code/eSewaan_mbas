<?php
$PAGE = 'pembayaran'; $TITLE = 'Pembayaran Bulanan';
require __DIR__ . '/includes/header.php';

$rows = [
    ['AK-100312', 'Kedai Runcit Pak Mat', 'Lot G-12, Pekan Rabu', 'Dis 2026', 450, 450, 'Dibayar'],
    ['AK-100318', 'Restoran Nasi Kandar Salmah', 'Lot 3, Medan Selera Stadium', 'Dis 2026', 680, 680, 'Dibayar'],
    ['AK-100325', 'Butik Aisyah Collection', 'Lot F-05, Pekan Rabu', 'Dis 2026', 520, 0, 'Belum Bayar'],
    ['AK-100331', 'Kedai Gunting Rambut Ali', 'Gerai 18, Pasar Besar', 'Dis 2026', 180, 90, 'Separa'],
    ['AK-100340', 'Warung Kopi Mak Long', 'Gerai 07, Medan Selera Stadium', 'Dis 2026', 220, 0, 'Belum Bayar'],
];
?>

<?php page_header('Pembayaran Bulanan', 'Rekod dan terima bayaran sewa bulanan premis.',
    '<select class="form-select" style="width:auto"><option>Disember 2026</option><option>November 2026</option><option>Oktober 2026</option></select>'
  . '<button class="btn btn-mbas"><i class="bi bi-plus-lg"></i> Rekod Bayaran</button>'); ?>

<div class="stat-grid">
    <?= stat_card('Bil Dikeluarkan', 'RM 498,900', 'bi-receipt', '1,106 akaun') ?>
    <?= stat_card('Telah Dikutip', 'RM 412,560', 'bi-check2-circle', '82.7% daripada jumlah bil') ?>
    <?= stat_card('Belum Dibayar', 'RM 86,340', 'bi-hourglass-split', '193 akaun', 'yellow') ?>
</div>

<div class="card-mbas">
    <?= filter_bar('Cari no. akaun atau premis...', ['Semua Status' => ['Dibayar', 'Separa', 'Belum Bayar'], 'Semua Kaedah' => ['Kaunter', 'FPX', 'Kad Debit/Kredit', 'DuitNow QR']]) ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Akaun</th><th>Premis</th><th>Bulan</th><th class="text-end">Amaun Bil</th><th class="text-end">Dibayar</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$ak, $biz, $lok, $bln, $bil, $bayar, $st]): ?>
                <tr>
                    <td class="mono"><?= $ak ?></td>
                    <td><div class="cell-main"><?= e($biz) ?></div><div class="cell-sub"><?= e($lok) ?></div></td>
                    <td><?= $bln ?></td>
                    <td class="text-end"><?= rm($bil) ?></td>
                    <td class="text-end fw-bold"><?= rm($bayar) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end">
                        <?php if ($st === 'Dibayar'): ?>
                            <a href="resit.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-receipt"></i> Resit</a>
                        <?php else: ?>
                            <button class="btn btn-mbas btn-sm"><i class="bi bi-cash"></i> Terima Bayaran</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '1,106') ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
