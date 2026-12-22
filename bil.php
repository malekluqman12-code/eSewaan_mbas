<?php
/**
 * Bil Bulanan — Portal Pemilik (pangkalan data).
 * Hanya bil bagi akaun sewaan pemilik yang sedang log masuk.
 * GET: tahun, status. GET ?cetak=<bill id> — paparan bil untuk dicetak / disimpan sebagai PDF.
 */
$PAGE = 'bil'; $TITLE = 'Bil Bulanan'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/kewangan.php';

const BIL_STATUS = ['Belum Bayar', 'Separa', 'Dalam Semakan', 'Tunggakan', 'Dibayar'];
$owner = kew_my_owner();
$oid = (int)($owner['id'] ?? 0);

/* ---------- Paparan cetak satu bil ---------- */
if (isset($_GET['cetak'])) {
    $b = kew_bills('b.id = ? AND r.owner_id = ?', [(int)$_GET['cetak'], $oid])[0] ?? null;
    if (!$b) { set_flash('Bil tidak dijumpai.', false); header('Location: bil.php'); exit; }
    $org = kew_org();
    $TITLE = 'Bil ' . $b['bill_no']; $CRUMB = 'Bil Bulanan';
    require __DIR__ . '/includes/header.php';
    page_header('Bil Sewa Premis', 'No. Bil ' . $b['bill_no'],
        '<a href="bil.php" class="btn btn-light-mbas"><i class="bi bi-arrow-left"></i> Kembali</a>'
      . '<button class="btn btn-mbas" onclick="window.print()"><i class="bi bi-printer"></i> Cetak / Simpan PDF</button>');
    $st = kew_bill_state($b); ?>
    <div class="doc">
        <div class="doc-header">
            <?= mbas_logo('md') ?>
            <div class="doc-org"><h2><?= e($org['name']) ?></h2><p><?= nl2br(e($org['address'])) ?></p></div>
            <div class="doc-title"><h3>BIL SEWA</h3><span><?= e($b['bill_no']) ?></span></div>
        </div>
        <div class="doc-body">
            <dl class="doc-meta">
                <div><dt>Kepada</dt><dd><?= e($b['owner_name']) ?></dd></div>
                <div><dt>Bulan Bil</dt><dd><?= e(kew_month_label($b['bill_month'])) ?></dd></div>
                <div><dt>Nama Perniagaan</dt><dd><?= e($b['business_name'] ?: '—') ?></dd></div>
                <div><dt>No. Akaun</dt><dd><?= e($b['account_no']) ?></dd></div>
                <div><dt>Premis</dt><dd><?= e($b['lot_no'] . ', ' . $b['location_name']) ?></dd></div>
                <div><dt>Tarikh Akhir Bayaran</dt><dd><?= kew_date($b['due_date']) ?></dd></div>
            </dl>
            <table class="table table-mbas">
                <thead><tr><th>Perkara</th><th class="text-end">Amaun</th></tr></thead>
                <tbody>
                    <tr><td>Sewa Premis Bulanan — <?= e(kew_month_label($b['bill_month'])) ?></td><td class="text-end"><?= rm($b['amount']) ?></td></tr>
                    <tr><td>Caj Lewat</td><td class="text-end"><?= rm($b['late_charge']) ?></td></tr>
                    <?php if ($b['paid'] > 0): ?><tr><td>Tolak: Bayaran diterima</td><td class="text-end">(<?= rm($b['paid']) ?>)</td></tr><?php endif; ?>
                </tbody>
            </table>
            <div class="doc-total">
                <div><div class="small text-muted fw-semibold">BAKI PERLU DIBAYAR</div><strong><?= rm(max(0, $b['balance'])) ?></strong>
                    <div class="small text-muted"><span>Status</span>: <span><?= e($st) ?></span></div></div>
                <?php if ($st === 'Dibayar'): ?><span class="stamp-paid">DIBAYAR</span><?php endif; ?>
            </div>
        </div>
        <div class="doc-footer"><span>Bil ini dijana oleh komputer. Bayaran boleh dibuat melalui Portal eSewaan atau di kaunter MBAS.</span><span>Dicetak: <?= date('d/m/Y H:i') ?></span></div>
    </div>
    <?php require __DIR__ . '/includes/footer.php'; exit;
}

/* ---------- Senarai bil ---------- */
$years = array_column(db_run('SELECT DISTINCT YEAR(b.bill_month) AS y FROM rental_bills b JOIN rentals r ON r.id = b.rental_id WHERE r.owner_id = ? ORDER BY y DESC', [$oid])->fetchAll(), 'y');
$tahun = in_array((int)($_GET['tahun'] ?? 0), array_map('intval', $years), true) ? (int)$_GET['tahun'] : 0;
$fStatus = in_array($_GET['status'] ?? '', BIL_STATUS, true) ? $_GET['status'] : '';
$w = "r.owner_id = ? AND b.status <> 'cancelled'"; $p = [$oid];
if ($tahun) { $w .= ' AND YEAR(b.bill_month) = ?'; $p[] = $tahun; }
$bills = array_values(array_filter(kew_bills($w, $p), fn($b) => !$fStatus || kew_bill_state($b) === $fStatus));
$total = count($bills);
$per = 12;
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / $per)));
$bills = array_slice($bills, ($page - 1) * $per, $per);
$receipt = [];
if ($bills) {
    $ids = array_column($bills, 'id');
    foreach (db_run('SELECT a.bill_id, rc.id FROM payment_allocations a JOIN payments py ON py.id = a.payment_id AND py.status = \'successful\'
                       JOIN receipts rc ON rc.payment_id = py.id AND rc.cancelled_at IS NULL
                      WHERE a.bill_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY rc.issued_at', $ids) as $x) $receipt[$x['bill_id']] = $x['id'];
}
$prem = db_row("SELECT p.lot_no, l.name FROM rentals r JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                 WHERE r.owner_id = ? ORDER BY r.status = 'active' DESC, r.end_date DESC LIMIT 1", [$oid]);

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Bil Bulanan', $prem ? 'Bil sewa premis ' . $prem['lot_no'] . ', ' . $prem['name'] . '.' : 'Bil sewa premis anda.',
    '<a href="bayar.php" class="btn btn-mbas"><i class="bi bi-credit-card"></i> Bayar Bil</a>'); ?>

<?= flash() ?>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="bil.php" data-server-filter>
        <select class="form-select" style="flex:0 1 160px" name="tahun" aria-label="Tahun" onchange="this.form.submit()">
            <option value="">Semua Tahun</option>
            <?php foreach ($years as $y): ?><option value="<?= (int)$y ?>"<?= $tahun === (int)$y ? ' selected' : '' ?>>Tahun <?= (int)$y ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" style="flex:0 1 180px" name="status" aria-label="Status" onchange="this.form.submit()">
            <option value="">Semua Status</option>
            <?php foreach (BIL_STATUS as $s): ?><option<?= $fStatus === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-light-mbas">Tapis</button></noscript>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Bulan</th><th>No. Bil</th><th class="text-end">Sewa</th><th class="text-end">Caj Lewat</th><th class="text-end">Jumlah</th><th>Tarikh Akhir</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$bills): ?>
                <tr class="table-empty"><td colspan="8"><i class="bi bi-inbox me-1"></i> <?= ($tahun || $fStatus) ? 'Tiada bil sepadan dengan penapis.' : 'Tiada bil untuk akaun anda.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($bills as $b): $st = kew_bill_state($b); ?>
                <tr>
                    <td class="cell-main"><?= e(kew_month_label($b['bill_month'])) ?></td>
                    <td class="mono"><?= e($b['bill_no']) ?></td>
                    <td class="text-end"><?= rm($b['amount']) ?></td>
                    <td class="text-end <?= (float)$b['late_charge'] ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= rm($b['late_charge']) ?></td>
                    <td class="text-end fw-bold"><?= rm($b['total']) ?><?= $st === 'Separa' || ($b['paid'] > 0 && $st !== 'Dibayar') ? '<div class="cell-sub">Baki ' . rm($b['balance']) . '</div>' : '' ?></td>
                    <td class="text-muted"><?= kew_date($b['due_date']) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end">
                        <div class="row-actions">
                            <a href="bil.php?cetak=<?= (int)$b['id'] ?>" class="btn-icon" title="Muat turun bil"><i class="bi bi-file-earmark-arrow-down"></i></a>
                            <?php if ($st === 'Dibayar'): ?>
                                <?php if (isset($receipt[$b['id']])): ?><a href="resit.php?id=<?= (int)$receipt[$b['id']] ?>" class="btn btn-light-mbas btn-sm"><i class="bi bi-receipt"></i> Resit</a><?php endif; ?>
                            <?php elseif ($st === 'Dalam Semakan'): ?>
                                <span class="small text-muted">Dalam semakan</span>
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
    <?= pager_nav($total, $page, $per) ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
