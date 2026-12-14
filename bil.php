<?php
$PAGE = 'bil'; $TITLE = 'Bil Bulanan'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';
?>

<?php page_header('Bil Bulanan', 'Bil sewa premis ' . $OWNER_PREMIS['lot'] . ', ' . $OWNER_PREMIS['lokasi'] . '.',
    '<a href="bayar.php" class="btn btn-mbas"><i class="bi bi-credit-card"></i> Bayar Bil</a>'); ?>

<div class="card-mbas">
    <div class="filter-bar">
        <select class="form-select" style="flex:0 1 160px"><option>Tahun 2026</option><option>Tahun 2025</option></select>
        <select class="form-select" style="flex:0 1 180px"><option>Semua Status</option><option>Belum Bayar</option><option>Dibayar</option><option>Tunggakan</option></select>
    </div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Bulan</th><th>No. Bil</th><th class="text-end">Sewa</th><th class="text-end">Caj Lewat</th><th class="text-end">Jumlah</th><th>Tarikh Akhir</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($OWNER_BILLS as [$bln, $no, $amt, $caj, $akhir, $st, $resit]): ?>
                <tr>
                    <td class="cell-main"><?= e($bln) ?></td>
                    <td class="mono"><?= $no ?></td>
                    <td class="text-end"><?= rm($amt) ?></td>
                    <td class="text-end <?= $caj ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= rm($caj) ?></td>
                    <td class="text-end fw-bold"><?= rm($amt + $caj) ?></td>
                    <td class="text-muted"><?= $akhir ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end">
                        <div class="row-actions">
                            <button class="btn-icon" title="Muat turun bil"><i class="bi bi-file-earmark-arrow-down"></i></button>
                            <?php if ($resit): ?>
                                <a href="resit.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-receipt"></i> Resit</a>
                            <?php else: ?>
                                <a href="bayar.php" class="btn btn-mbas btn-sm">Bayar</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($OWNER_BILLS), count($OWNER_BILLS)) ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
