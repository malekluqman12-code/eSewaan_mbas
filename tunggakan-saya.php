<?php
$PAGE = 'tunggakan-saya'; $TITLE = 'Tunggakan Saya'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';
$arrears = array_filter($OWNER_BILLS, fn($b) => $b[5] === 'Tunggakan');
?>

<?php page_header('Tunggakan Saya', 'Bil yang telah melepasi tarikh akhir bayaran.',
    '<a href="bayar.php" class="btn btn-mbas"><i class="bi bi-credit-card"></i> Jelaskan Tunggakan</a>'); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Tunggakan', rm($OWNER_ARREARS), 'bi-exclamation-triangle', 'Termasuk caj lewat', 'red') ?>
    <?= stat_card('Bil Tertunggak', count($arrears), 'bi-receipt') ?>
    <?= stat_card('Status Notis', 'Notis 1', 'bi-envelope', 'Dihantar 15/10/2026', 'yellow') ?>
</div>

<div class="alert-mbas mb-4">
    <i class="bi bi-hourglass-split"></i>
    <div>Bukti pembayaran <strong class="mono">BK-0101</strong> bagi bil September 2026 sedang disemak. Tunggakan akan dikemaskini selepas pengesahan pihak MBAS.</div>
</div>

<div class="card-mbas">
    <div class="card-head"><div><h2>Butiran Tunggakan</h2></div></div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Bulan</th><th>No. Bil</th><th>Tarikh Akhir</th><th class="text-end">Sewa</th><th class="text-end">Caj Lewat</th><th class="text-end">Baki</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($arrears as [$bln, $no, $amt, $caj, $akhir, $st]): ?>
                <tr>
                    <td class="cell-main"><?= e($bln) ?></td>
                    <td class="mono"><?= $no ?></td>
                    <td class="text-danger fw-semibold"><?= $akhir ?></td>
                    <td class="text-end"><?= rm($amt) ?></td>
                    <td class="text-end text-danger"><?= rm($caj) ?></td>
                    <td class="text-end fw-bold"><?= rm($amt + $caj) ?></td>
                    <td><?= status_badge($st) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr style="background:var(--mbas-light)"><th colspan="5" class="ps-3 py-3">JUMLAH TUNGGAKAN</th><th class="text-end text-mbas"><?= rm($OWNER_ARREARS) ?></th><th></th></tr></tfoot>
        </table>
    </div>
</div>

<div class="alert-mbas warn mt-4">
    <i class="bi bi-info-circle-fill"></i>
    <div>Tunggakan melebihi 3 bulan boleh menyebabkan tindakan penguatkuasaan termasuk penamatan perjanjian sewaan. Sila jelaskan bayaran secepat mungkin.</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
