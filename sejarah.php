<?php
$PAGE = 'sejarah'; $TITLE = 'Sejarah Pembayaran';
require __DIR__ . '/includes/header.php';

$rows = [
    ['RS-2026-01284', '10/12/2026 10:42', 'Kedai Runcit Pak Mat', 'AK-100312', 'FPX', 450, 'Berjaya'],
    ['RS-2026-01283', '09/12/2026 15:10', 'Restoran Nasi Kandar Salmah', 'AK-100318', 'Kaunter', 680, 'Berjaya'],
    ['RS-2026-01282', '09/12/2026 11:05', 'Butik Aisyah Collection', 'AK-100325', 'DuitNow QR', 520, 'Menunggu'],
    ['RS-2026-01281', '08/12/2026 09:30', 'Kedai Gunting Rambut Ali', 'AK-100331', 'Kaunter', 90, 'Berjaya'],
    ['RS-2026-01280', '08/12/2026 08:12', 'Warung Kopi Mak Long', 'AK-100340', 'Kad Debit', 220, 'Gagal'],
    ['RS-2026-01279', '07/12/2026 16:47', 'Kedai Elektrik Lim', 'AK-100355', 'FPX', 1350, 'Berjaya'],
];
?>

<?php page_header('Sejarah Pembayaran', 'Semua transaksi pembayaran sewa yang direkodkan.',
    '<button class="btn btn-outline-mbas"><i class="bi bi-printer"></i> Cetak</button>'
  . '<button class="btn btn-outline-mbas"><i class="bi bi-file-earmark-excel"></i> Eksport</button>'); ?>

<div class="card-mbas">
    <div class="filter-bar">
        <div class="search-box"><i class="bi bi-search"></i><input type="search" class="form-control" placeholder="Cari no. resit, akaun atau premis..."></div>
        <input type="date" class="form-control" style="flex:0 1 170px" value="2026-12-01">
        <input type="date" class="form-control" style="flex:0 1 170px" value="2026-12-10">
        <select class="form-select"><option>Semua Kaedah</option><option>Kaunter</option><option>FPX</option><option>Kad Debit</option><option>DuitNow QR</option></select>
        <button class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
    </div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Resit</th><th>Tarikh &amp; Masa</th><th>Premis</th><th>Kaedah</th><th class="text-end">Amaun</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$no, $tkh, $biz, $ak, $kaedah, $amt, $st]): ?>
                <tr>
                    <td class="mono"><?= $no ?></td>
                    <td class="small"><?= $tkh ?></td>
                    <td><div class="cell-main"><?= e($biz) ?></div><div class="cell-sub"><?= $ak ?></div></td>
                    <td><?= e($kaedah) ?></td>
                    <td class="text-end fw-bold"><?= rm($amt) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end"><a href="resit.php" class="btn-icon" title="Lihat resit"><i class="bi bi-receipt"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '14,382') ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
