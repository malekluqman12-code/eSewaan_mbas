<?php
/**
 * Tunggakan Saya — Portal Pemilik (pangkalan data).
 * Bil pemilik yang sedang log masuk yang melepasi tarikh akhir dengan baki > 0, notis terkini dan bukti dalam semakan.
 */
$PAGE = 'tunggakan-saya'; $TITLE = 'Tunggakan Saya'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/kewangan.php';

$owner = kew_my_owner();
$oid = (int)($owner['id'] ?? 0);
$arrears = array_values(array_filter(kew_bills("r.owner_id = ? AND b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE()", [$oid], 'b.bill_month'),
                                     fn($b) => $b['balance'] > 0.004));
$sum = array_sum(array_column($arrears, 'balance'));
$notice = db_row('SELECT n.notice_level, n.sent_at FROM arrears_notices n JOIN rentals r ON r.id = n.rental_id WHERE r.owner_id = ? ORDER BY n.sent_at DESC, n.id DESC LIMIT 1', [$oid]);
$review = db_run("SELECT py.payment_ref, (SELECT GROUP_CONCAT(DATE_FORMAT(b.bill_month, '%Y-%m-01') ORDER BY b.bill_month) FROM payment_allocations a JOIN rental_bills b ON b.id = a.bill_id WHERE a.payment_id = py.id) AS months
                    FROM payments py JOIN rentals r ON r.id = py.rental_id WHERE r.owner_id = ? AND py.status IN ('pending', 'under_review') ORDER BY py.created_at", [$oid])->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Tunggakan Saya', 'Bil yang telah melepasi tarikh akhir bayaran.',
    $arrears ? '<a href="bayar.php" class="btn btn-mbas"><i class="bi bi-credit-card"></i> Jelaskan Tunggakan</a>' : ''); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Tunggakan', rm($sum), 'bi-exclamation-triangle', 'Termasuk caj lewat', 'red') ?>
    <?= stat_card('Bil Tertunggak', count($arrears), 'bi-receipt') ?>
    <?= stat_card('Status Notis', $notice ? e(KEW_NOTICE_LEVEL[$notice['notice_level']]) : 'Tiada', 'bi-envelope', $notice ? 'Dihantar ' . kew_date($notice['sent_at']) : 'Belum ada notis', 'yellow') ?>
</div>

<?php foreach ($review as $rv): $m = $rv['months'] ? array_map('kew_month_label', explode(',', $rv['months'])) : []; ?>
<div class="alert-mbas mb-4">
    <i class="bi bi-hourglass-split"></i>
    <div>Bukti pembayaran <strong class="mono"><?= e($rv['payment_ref']) ?></strong><?= $m ? ' bagi bil ' . e(implode(', ', $m)) : '' ?> sedang disemak. Tunggakan akan dikemaskini selepas pengesahan pihak MBAS.</div>
</div>
<?php endforeach; ?>

<div class="card-mbas">
    <div class="card-head"><div><h2>Butiran Tunggakan</h2></div></div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Bulan</th><th>No. Bil</th><th>Tarikh Akhir</th><th class="text-end">Sewa</th><th class="text-end">Caj Lewat</th><th class="text-end">Baki</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (!$arrears): ?>
                <tr class="table-empty"><td colspan="7"><i class="bi bi-check-circle me-1"></i> Tiada tunggakan. Terima kasih kerana membayar sewa tepat pada masanya.</td></tr>
            <?php endif; ?>
            <?php foreach ($arrears as $b): ?>
                <tr>
                    <td class="cell-main"><?= e(kew_month_label($b['bill_month'])) ?></td>
                    <td class="mono"><?= e($b['bill_no']) ?></td>
                    <td class="text-danger fw-semibold"><?= kew_date($b['due_date']) ?></td>
                    <td class="text-end"><?= rm($b['amount']) ?></td>
                    <td class="text-end text-danger"><?= rm($b['late_charge']) ?></td>
                    <td class="text-end fw-bold"><?= rm($b['balance']) ?></td>
                    <td><?= status_badge(kew_bill_state($b)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($arrears): ?>
            <tfoot><tr style="background:var(--mbas-light)"><th colspan="5" class="ps-3 py-3">JUMLAH TUNGGAKAN</th><th class="text-end text-mbas"><?= rm($sum) ?></th><th></th></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="alert-mbas warn mt-4">
    <i class="bi bi-info-circle-fill"></i>
    <div>Tunggakan melebihi 3 bulan boleh menyebabkan tindakan penguatkuasaan termasuk penamatan perjanjian sewaan. Sila jelaskan bayaran secepat mungkin.</div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
