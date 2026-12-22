<?php
/**
 * Resit Pembayaran (pangkalan data). GET ?id=<receipt id>
 * Akses: Super Admin; Admin dengan modul sejarah / pembayaran / pengesahan;
 *        Pemilik hanya bagi resit akaun sewaannya sendiri.
 */
require_once __DIR__ . '/includes/config.php';
$ALLOW = ['superadmin', 'admin', 'pemilik'];
$PERM = ['sejarah', 'pembayaran', 'pengesahan']; // Admin perlu salah satu
require_access($ALLOW, $PERM);
require_once __DIR__ . '/includes/kewangan.php';
$owner = user_role() === 'pemilik';
$PAGE = $owner ? 'sejarah-saya' : 'sejarah'; $TITLE = 'Resit Pembayaran'; $CRUMB = 'Resit Pembayaran';
$back = $owner ? 'sejarah-saya.php' : 'sejarah.php';

$rc = db_row('SELECT rc.*, py.payment_ref, py.method, py.channel, py.bank_ref, py.paid_at, py.status AS pay_status,
                     r.account_no, r.business_name, o.full_name, o.user_id AS owner_uid, p.lot_no, p.code AS premise_code, l.name AS location_name,
                     (SELECT name FROM users u WHERE u.id = rc.issued_by) AS issuer
                FROM receipts rc JOIN payments py ON py.id = rc.payment_id JOIN rentals r ON r.id = py.rental_id
                JOIN owners o ON o.id = r.owner_id JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
               WHERE rc.id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$rc || ($owner && (int)$rc['owner_uid'] !== (int)current_user()['uid'])) {
    set_flash('Resit tidak dijumpai.', false);
    header('Location: ' . $back); exit;
}
$lines = db_run('SELECT a.amount AS alloc, b.bill_no, b.bill_month, b.amount, b.late_charge
                   FROM payment_allocations a JOIN rental_bills b ON b.id = a.bill_id
                  WHERE a.payment_id = ? ORDER BY b.bill_month', [$rc['payment_id']])->fetchAll();
$t = strtotime($rc['paid_at'] ?: $rc['issued_at']);
$when = date('d/m/Y, g:i', $t) . ' ' . ((int)date('G', $t) < 12 ? 'pagi' : ((int)date('G', $t) < 19 ? 'petang' : 'malam'));
$cancelled = !empty($rc['cancelled_at']);
$org = kew_org();

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Resit Pembayaran', 'No. Resit ' . $rc['receipt_no'],
    '<a href="' . $back . '" class="btn btn-light-mbas"><i class="bi bi-arrow-left"></i> Kembali</a>'
  . '<button class="btn btn-mbas" onclick="window.print()"><i class="bi bi-printer"></i> Cetak Resit</button>'); ?>

<div class="doc">
    <div class="doc-header">
        <?= mbas_logo('md') ?>
        <div class="doc-org">
            <h2><?= e($org['name']) ?></h2>
            <p><?= nl2br(e($org['address'])) ?><?= $org['phone'] ? '<br>Tel: ' . e($org['phone']) : '' ?><?= $org['email'] ? ' · ' . e($org['email']) : '' ?></p>
        </div>
        <div class="doc-title">
            <h3>RESIT RASMI</h3>
            <span><?= e($rc['receipt_no']) ?></span>
        </div>
    </div>

    <div class="doc-body">
        <dl class="doc-meta">
            <div><dt>Diterima Daripada</dt><dd><?= e($rc['full_name']) ?></dd></div>
            <div><dt>Tarikh &amp; Masa</dt><dd><?= e($when) ?></dd></div>
            <div><dt>Nama Perniagaan</dt><dd><?= e($rc['business_name'] ?: '—') ?></dd></div>
            <div><dt>No. Akaun</dt><dd><?= e($rc['account_no']) ?></dd></div>
            <div><dt>Premis</dt><dd><?= e($rc['lot_no'] . ', ' . $rc['location_name']) ?></dd></div>
            <div><dt>Kaedah Bayaran</dt><dd><?= e(($rc['channel'] ?: KEW_METHOD[$rc['method']]) . ($rc['bank_ref'] ? ' — Ref. ' . $rc['bank_ref'] : '')) ?></dd></div>
            <div><dt>No. Rujukan Bayaran</dt><dd class="mono"><?= e($rc['payment_ref']) ?></dd></div>
            <div><dt>Dikeluarkan Oleh</dt><dd><?= e($rc['issuer'] ?: 'Sistem eSewaan') ?></dd></div>
        </dl>

        <table class="table table-mbas">
            <thead><tr><th>Perkara</th><th>Tempoh</th><th class="text-end">Amaun</th></tr></thead>
            <tbody>
            <?php if (!$lines): ?>
                <tr><td>Sewa Premis Bulanan</td><td>—</td><td class="text-end"><?= rm($rc['amount']) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($lines as $ln):
                $sewa = min((float)$ln['alloc'], (float)$ln['amount']);
                $caj = round((float)$ln['alloc'] - $sewa, 2);
                $full = (float)$ln['alloc'] + 0.005 >= (float)$ln['amount'] + (float)$ln['late_charge']; ?>
                <tr><td>Sewa Premis Bulanan<?= $full ? '' : ' (bayaran separa)' ?><div class="cell-sub mono"><?= e($ln['bill_no']) ?></div></td><td><?= e(kew_month_label($ln['bill_month'])) ?></td><td class="text-end"><?= rm($sewa) ?></td></tr>
                <?php if ($caj > 0 || (float)$ln['late_charge'] > 0): ?>
                    <tr><td>Caj Lewat</td><td><?= e(kew_month_label($ln['bill_month'])) ?></td><td class="text-end"><?= rm($caj) ?></td></tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="doc-total">
            <div>
                <div class="small text-muted fw-semibold">JUMLAH DIBAYAR</div>
                <strong><?= rm($rc['amount']) ?></strong>
                <div class="small text-muted"><?= e(kew_words($rc['amount'])) ?></div>
            </div>
            <?php if ($cancelled): ?>
                <span class="stamp-paid" style="color:var(--mbas-red);border-color:var(--mbas-red)">DIBATALKAN</span>
            <?php else: ?>
                <span class="stamp-paid">DIBAYAR</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="doc-footer">
        <span>Resit ini dijana oleh komputer dan tidak memerlukan tandatangan.</span>
        <span>Dicetak: <?= date('d/m/Y H:i') ?></span>
    </div>
</div>
<?php if (!empty($_GET['cetak'])): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
