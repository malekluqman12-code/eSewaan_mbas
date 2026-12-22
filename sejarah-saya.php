<?php
/**
 * Sejarah Pembayaran & Resit — Portal Pemilik (pangkalan data).
 * Hanya bayaran bagi akaun sewaan pemilik yang sedang log masuk. GET: tahun, status.
 */
$PAGE = 'sejarah-saya'; $TITLE = 'Sejarah & Resit'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/kewangan.php';

$owner = kew_my_owner();
$oid = (int)($owner['id'] ?? 0);
$years = array_column(db_run('SELECT DISTINCT YEAR(COALESCE(py.paid_at, py.created_at)) AS y FROM payments py JOIN rentals r ON r.id = py.rental_id
                               WHERE r.owner_id = ? ORDER BY y DESC', [$oid])->fetchAll(), 'y');
$tahun = in_array((int)($_GET['tahun'] ?? 0), array_map('intval', $years), true) ? (int)$_GET['tahun'] : 0;
$ST = ['successful' => 'Berjaya', 'review' => 'Dalam Semakan', 'rejected' => 'Ditolak', 'failed' => 'Gagal'];
$fStatus = isset($ST[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$w = 'r.owner_id = ?'; $p = [$oid];
if ($tahun) { $w .= ' AND YEAR(COALESCE(py.paid_at, py.created_at)) = ?'; $p[] = $tahun; }
if ($fStatus === 'review') $w .= " AND py.status IN ('pending', 'under_review')";
elseif ($fStatus) { $w .= ' AND py.status = ?'; $p[] = $fStatus; }
$from = "FROM payments py JOIN rentals r ON r.id = py.rental_id LEFT JOIN receipts rc ON rc.payment_id = py.id AND rc.cancelled_at IS NULL WHERE $w";
$total = (int)db_value("SELECT COUNT(*) $from", $p);
$per = 12;
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / $per)));
$rows = db_run("SELECT py.*, rc.id AS receipt_id, rc.receipt_no, r.account_no,
                       (SELECT GROUP_CONCAT(DATE_FORMAT(b.bill_month, '%Y-%m-01') ORDER BY b.bill_month SEPARATOR ',')
                          FROM payment_allocations a JOIN rental_bills b ON b.id = a.bill_id WHERE a.payment_id = py.id) AS months
                $from ORDER BY COALESCE(py.paid_at, py.created_at) DESC, py.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p)->fetchAll();
$accounts = array_column(db_run('SELECT account_no FROM rentals WHERE owner_id = ? ORDER BY start_date DESC', [$oid])->fetchAll(), 'account_no');

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Sejarah Pembayaran & Resit', $accounts ? 'Semua pembayaran yang dibuat bagi akaun ' . implode(', ', $accounts) . '.' : 'Semua pembayaran yang dibuat bagi akaun anda.'); ?>

<?= flash() ?>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="sejarah-saya.php" data-server-filter>
        <select class="form-select" style="flex:0 1 160px" name="tahun" aria-label="Tahun" onchange="this.form.submit()">
            <option value="">Semua Tahun</option>
            <?php foreach ($years as $y): ?><option value="<?= (int)$y ?>"<?= $tahun === (int)$y ? ' selected' : '' ?>>Tahun <?= (int)$y ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" style="flex:0 1 200px" name="status" aria-label="Status" onchange="this.form.submit()">
            <option value="">Semua Status</option>
            <?php foreach ($ST as $k => $v): ?><option value="<?= $k ?>"<?= $fStatus === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-light-mbas">Tapis</button></noscript>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Resit / Rujukan</th><th>Tarikh</th><th>Bil</th><th>Kaedah</th><th class="text-end">Amaun</th><th>Status</th><th class="text-end">Resit</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="7"><i class="bi bi-inbox me-1"></i> <?= ($tahun || $fStatus) ? 'Tiada rekod sepadan dengan penapis.' : 'Tiada rekod pembayaran.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $st = in_array($r['status'], ['pending', 'under_review'], true) ? 'Dalam Semakan' : KEW_PAY_STATUS[$r['status']];
                $m = $r['months'] ? array_map('kew_month_label', explode(',', $r['months'])) : []; ?>
                <tr>
                    <td class="mono"><?= e($r['receipt_no'] ?: $r['payment_ref']) ?></td>
                    <td class="text-muted"><?= kew_date($r['paid_at'] ?: $r['created_at']) ?></td>
                    <td class="cell-main"><?= e($m ? (count($m) > 2 ? $m[0] . ' – ' . end($m) : implode(', ', $m)) : '—') ?></td>
                    <td><?= e($r['channel'] ?: KEW_METHOD[$r['method']]) ?></td>
                    <td class="text-end fw-bold"><?= rm($r['amount']) ?></td>
                    <td><?= status_badge($st) ?><?php if ($r['status'] === 'rejected' && $r['rejection_reason']): ?><div class="cell-sub mt-1"><?= e($r['rejection_reason']) ?></div><?php endif; ?></td>
                    <td class="text-end">
                        <?php if ($r['receipt_id']): ?>
                            <div class="row-actions">
                                <a href="resit.php?id=<?= (int)$r['receipt_id'] ?>" class="btn btn-light-mbas btn-sm"><i class="bi bi-eye"></i> Lihat</a>
                                <a href="resit.php?id=<?= (int)$r['receipt_id'] ?>&amp;cetak=1" class="btn-icon" title="Cetak / Muat turun"><i class="bi bi-printer"></i></a>
                            </div>
                        <?php elseif ($st === 'Dalam Semakan'): ?>
                            <span class="small text-muted">Selepas disahkan</span>
                        <?php elseif (in_array($r['status'], ['rejected', 'failed'], true)): ?>
                            <a href="bayar.php" class="btn btn-mbas btn-sm">Hantar Semula</a>
                        <?php else: ?><span class="small text-muted">—</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, $per) ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
