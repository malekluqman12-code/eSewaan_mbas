<?php
$PAGE = 'sejarah-saya'; $TITLE = 'Sejarah & Resit'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';
?>

<?php page_header('Sejarah Pembayaran & Resit', 'Semua pembayaran yang dibuat bagi akaun ' . $OWNER_PREMIS['akaun'] . '.'); ?>

<div class="card-mbas">
    <div class="filter-bar">
        <select class="form-select" style="flex:0 1 160px"><option>Tahun 2026</option><option>Tahun 2025</option></select>
        <select class="form-select" style="flex:0 1 200px"><option>Semua Status</option><option>Berjaya</option><option>Dalam Semakan</option><option>Ditolak</option></select>
    </div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Resit / Rujukan</th><th>Tarikh</th><th>Bil</th><th>Kaedah</th><th class="text-end">Amaun</th><th>Status</th><th class="text-end">Resit</th></tr></thead>
            <tbody>
            <?php foreach ($OWNER_PAYMENTS as [$no, $tkh, $bil, $kaedah, $amt, $st]): ?>
                <tr>
                    <td class="mono"><?= $no ?></td>
                    <td class="text-muted"><?= $tkh ?></td>
                    <td class="cell-main"><?= e($bil) ?></td>
                    <td><?= e($kaedah) ?></td>
                    <td class="text-end fw-bold"><?= rm($amt) ?></td>
                    <td><?= status_badge($st) ?><?php if ($st === 'Ditolak'): ?><div class="cell-sub mt-1">Bukti tidak jelas</div><?php endif; ?></td>
                    <td class="text-end">
                        <?php if ($st === 'Berjaya'): ?>
                            <div class="row-actions">
                                <a href="resit.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-eye"></i> Lihat</a>
                                <a href="resit.php" class="btn-icon" title="Cetak / Muat turun"><i class="bi bi-printer"></i></a>
                            </div>
                        <?php elseif ($st === 'Dalam Semakan'): ?>
                            <span class="small text-muted">Selepas disahkan</span>
                        <?php else: ?>
                            <a href="bayar.php" class="btn btn-mbas btn-sm">Hantar Semula</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($OWNER_PAYMENTS), count($OWNER_PAYMENTS)) ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
