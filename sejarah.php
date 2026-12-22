<?php
/**
 * Sejarah Pembayaran (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `sejarah`.
 * GET: q (no. resit / rujukan / akaun / premis), dari, hingga (tarikh bayar), kaedah, status, page.
 * GET ?eksport=csv — muat turun CSV mengikut penapis semasa (direkod dalam audit log).
 */
$PAGE = 'sejarah'; $TITLE = 'Sejarah Pembayaran';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'sejarah');
require_once __DIR__ . '/includes/kewangan.php';

const SJ_PER_PAGE = 15;
$f = [
    'q' => trim((string)($_GET['q'] ?? '')),
    'dari' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['dari'] ?? '') ? $_GET['dari'] : '',
    'hingga' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hingga'] ?? '') ? $_GET['hingga'] : '',
    'kaedah' => isset(KEW_METHOD[$_GET['kaedah'] ?? '']) ? $_GET['kaedah'] : '',
    'status' => isset(KEW_PAY_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '',
];
$w = ['1=1']; $p = [];
if ($f['q'] !== '') {
    $like = '%' . addcslashes($f['q'], '%_\\') . '%';
    $w[] = '(rc.receipt_no LIKE ? OR py.payment_ref LIKE ? OR r.account_no LIKE ? OR r.business_name LIKE ? OR o.full_name LIKE ? OR p.code LIKE ? OR p.lot_no LIKE ?)';
    array_push($p, ...array_fill(0, 7, $like));
}
if ($f['dari']) { $w[] = 'py.paid_at >= ?'; $p[] = $f['dari'] . ' 00:00:00'; }
if ($f['hingga']) { $w[] = 'py.paid_at <= ?'; $p[] = $f['hingga'] . ' 23:59:59'; }
if ($f['kaedah']) { $w[] = 'py.method = ?'; $p[] = $f['kaedah']; }
if ($f['status']) { $w[] = 'py.status = ?'; $p[] = $f['status']; }
$from = 'FROM payments py JOIN rentals r ON r.id = py.rental_id JOIN owners o ON o.id = r.owner_id
         JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
         LEFT JOIN receipts rc ON rc.payment_id = py.id
        WHERE ' . implode(' AND ', $w);
$select = 'SELECT py.*, rc.id AS receipt_id, rc.receipt_no, rc.cancelled_at, r.account_no, r.business_name, o.full_name,
                  p.code AS premise_code, p.lot_no, l.name AS location_name ';
$order = ' ORDER BY COALESCE(py.paid_at, py.created_at) DESC, py.id DESC';

if (($_GET['eksport'] ?? '') === 'csv') {
    $all = db_run($select . $from . $order, $p)->fetchAll();
    audit_log('payments.export', 'payments', null, null, ['rekod' => count($all), 'penapis' => array_filter($f)]);
    kew_csv('sejarah-pembayaran-' . date('Ymd-His') . '.csv',
        ['No. Resit', 'No. Rujukan', 'Tarikh Bayar', 'No. Akaun', 'Perniagaan', 'Pemilik', 'Premis', 'Kaedah', 'Saluran', 'Rujukan Bank', 'Amaun (RM)', 'Status'],
        array_map(fn($r) => [$r['receipt_no'] ?? '', $r['payment_ref'], $r['paid_at'] ? date('d/m/Y H:i', strtotime($r['paid_at'])) : '', $r['account_no'],
                             $r['business_name'], $r['full_name'], $r['lot_no'] . ', ' . $r['location_name'], KEW_METHOD[$r['method']], $r['channel'],
                             $r['bank_ref'], number_format((float)$r['amount'], 2, '.', ''), KEW_PAY_STATUS[$r['status']]], $all));
}

$sum = db_row('SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN py.status = \'successful\' THEN py.amount END), 0) AS ok ' . $from, $p);
$total = (int)$sum['n'];
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / SJ_PER_PAGE)));
$rows = db_run($select . $from . $order . ' LIMIT ' . SJ_PER_PAGE . ' OFFSET ' . (($page - 1) * SJ_PER_PAGE), $p)->fetchAll();
$exportUrl = 'sejarah.php?' . http_build_query(array_filter($f) + ['eksport' => 'csv']);

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Sejarah Pembayaran', 'Semua transaksi pembayaran sewa yang direkodkan.',
    '<button type="button" class="btn btn-outline-mbas" onclick="window.print()"><i class="bi bi-printer"></i> Cetak</button>'
  . '<a href="' . e($exportUrl) . '" class="btn btn-outline-mbas"><i class="bi bi-file-earmark-excel"></i> Eksport</a>'); ?>

<?= flash() ?>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="sejarah.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i><input type="search" class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="Cari no. resit, akaun atau premis..."></div>
        <input type="date" class="form-control" style="flex:0 1 170px" name="dari" value="<?= e($f['dari']) ?>" aria-label="Dari tarikh" title="Dari tarikh">
        <input type="date" class="form-control" style="flex:0 1 170px" name="hingga" value="<?= e($f['hingga']) ?>" aria-label="Hingga tarikh" title="Hingga tarikh">
        <select class="form-select" name="kaedah" aria-label="Kaedah">
            <option value="">Semua Kaedah</option>
            <?php foreach (KEW_METHOD as $k => $v): ?><option value="<?= $k ?>"<?= $f['kaedah'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" name="status" aria-label="Status">
            <option value="">Semua Status</option>
            <?php foreach (KEW_PAY_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if (array_filter($f)): ?><a href="sejarah.php" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Resit</th><th>Tarikh &amp; Masa</th><th>Premis</th><th>Kaedah</th><th class="text-end">Amaun</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="7"><i class="bi bi-inbox me-1"></i> <?= array_filter($f) ? 'Tiada rekod sepadan dengan carian atau penapis.' : 'Tiada rekod pembayaran.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="mono"><?= e($r['receipt_no'] ?: '—') ?><div class="cell-sub"><?= e($r['payment_ref']) ?></div></td>
                    <td class="small"><?= kew_datetime($r['paid_at'] ?: $r['created_at']) ?></td>
                    <td><div class="cell-main"><?= e($r['business_name'] ?: $r['premise_code']) ?></div><div class="cell-sub"><?= e($r['account_no']) ?> · <?= e($r['lot_no'] . ', ' . $r['location_name']) ?></div></td>
                    <td><?= e(KEW_METHOD[$r['method']]) ?><?= $r['channel'] && $r['channel'] !== KEW_METHOD[$r['method']] ? '<div class="cell-sub">' . e($r['channel']) . '</div>' : '' ?></td>
                    <td class="text-end fw-bold"><?= rm($r['amount']) ?></td>
                    <td><?= status_badge(KEW_PAY_STATUS[$r['status']]) ?></td>
                    <td class="text-end">
                        <?php if ($r['receipt_id']): ?>
                            <a href="resit.php?id=<?= (int)$r['receipt_id'] ?>" class="btn-icon" title="Lihat resit"><i class="bi bi-receipt"></i></a>
                        <?php elseif ($r['proof_file'] && can('pengesahan')): ?>
                            <a href="pengesahan.php?tab=semua&amp;q=<?= e(urlencode($r['payment_ref'])) ?>" class="btn-icon" title="Lihat bukti bayaran"><i class="bi bi-file-earmark-image"></i></a>
                        <?php else: ?><span class="text-muted small">—</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="px-3 pt-2 small text-muted">Jumlah bayaran berjaya (mengikut penapis): <strong><?= rm($sum['ok']) ?></strong></div>
    <?= pager_nav($total, $page, SJ_PER_PAGE) ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
