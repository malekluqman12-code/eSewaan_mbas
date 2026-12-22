<?php
/**
 * Laporan (pangkalan data, baca sahaja).
 * Akses: Super Admin, atau Admin dengan modul `laporan`.
 * GET: jenis (kutipan | tunggakan | penghunian | perjanjian), dari & hingga (YYYY-MM), lokasi.
 *  - Kutipan    : bil, kutipan (bayaran berjaya) & baki bagi bil dalam tempoh, mengikut lokasi.
 *  - Tunggakan  : akaun bertunggak pada hari ini (tempoh tidak digunakan).
 *  - Penghunian : status premis semasa mengikut lokasi (Disewa = ada sewaan aktif meliputi hari ini).
 *  - Perjanjian : perjanjian yang tempohnya bertindih dengan tempoh dipilih.
 * Cetak / PDF menggunakan dialog cetak pelayar (pilih "Simpan sebagai PDF").
 */
$PAGE = 'laporan'; $TITLE = 'Laporan';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'laporan');
require_once __DIR__ . '/includes/kewangan.php';
require_once __DIR__ . '/includes/premis_status.php';

$JENIS = [
    'kutipan'    => ['bi-cash-stack', 'Laporan Kutipan Sewa', 'Ringkasan kutipan mengikut bulan & lokasi'],
    'tunggakan'  => ['bi-exclamation-triangle', 'Laporan Tunggakan', 'Senarai akaun tertunggak & umur hutang'],
    'penghunian' => ['bi-shop', 'Laporan Penghunian Premis', 'Status disewa / kosong mengikut lokasi'],
    'perjanjian' => ['bi-file-earmark-text', 'Laporan Perjanjian Sewaan', 'Perjanjian aktif, tamat & pembaharuan'],
];
$jenis = isset($JENIS[$_GET['jenis'] ?? '']) ? $_GET['jenis'] : 'kutipan';
$dari = kew_month_param($_GET['dari'] ?? '') ?? date('Y-m-01');
$hingga = kew_month_param($_GET['hingga'] ?? '') ?? date('Y-m-01');
if ($hingga < $dari) [$dari, $hingga] = [$hingga, $dari];
$hinggaEnd = date('Y-m-t', strtotime($hingga));
$locations = db_run('SELECT id, name FROM locations ORDER BY name')->fetchAll();
$lokasi = in_array((int)($_GET['lokasi'] ?? 0), array_map('intval', array_column($locations, 'id')), true) ? (int)$_GET['lokasi'] : 0;
$lokName = $lokasi ? array_column($locations, 'name', 'id')[$lokasi] : '';
$tempoh = $dari === $hingga ? 'Bagi Bulan ' . kew_month_label($dari) : 'Bagi Tempoh ' . kew_month_label($dari) . ' – ' . kew_month_label($hingga);
$lokW = $lokasi ? ' AND l.id = ' . $lokasi : '';   // integer disahkan di atas

$data = [];
if ($jenis === 'kutipan') {
    $data = db_run("SELECT l.name, COUNT(DISTINCT r.premise_id) AS premis, SUM(b.amount + b.late_charge) AS bil, SUM(" . KEW_SQL_PAID . ") AS kutipan
                      FROM rental_bills b JOIN rentals r ON r.id = b.rental_id JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                     WHERE b.status <> 'cancelled' AND b.bill_month BETWEEN ? AND ? $lokW
                     GROUP BY l.id ORDER BY l.name", [$dari, $hingga])->fetchAll();
    $tempohNote = $tempoh;
} elseif ($jenis === 'tunggakan') {
    $data = kew_arrears($lokasi ? 'l.id = ?' : '1=1', $lokasi ? [$lokasi] : []);
    $tempohNote = 'Sehingga ' . date('d/m/Y');
} elseif ($jenis === 'penghunian') {
    $data = db_run("SELECT l.name, COUNT(p.id) AS jumlah,
                           SUM(EXISTS (SELECT 1 FROM rentals r WHERE " . PREMIS_SQL_ACTIVE_NOW . ")) AS disewa,
                           SUM(p.status = 'maintenance') AS selenggara, SUM(p.status = 'inactive') AS tidak_aktif
                      FROM locations l LEFT JOIN premises p ON p.location_id = l.id
                     WHERE 1=1 $lokW GROUP BY l.id ORDER BY l.name")->fetchAll();
    $tempohNote = 'Status pada ' . date('d/m/Y');
} else {
    $data = db_run("SELECT r.agreement_no, r.account_no, r.business_name, r.start_date, r.end_date, r.monthly_rent, r.status,
                           DATEDIFF(r.end_date, CURDATE()) AS days_left, o.full_name, p.code, p.lot_no, l.name AS location_name
                      FROM rentals r JOIN owners o ON o.id = r.owner_id JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                     WHERE r.start_date <= ? AND r.end_date >= ? $lokW
                     ORDER BY l.name, r.end_date", [$hinggaEnd, $dari])->fetchAll();
    $tempohNote = $tempoh;
}
$rentalState = function ($r) {
    if ($r['status'] === 'active') return $r['days_left'] < 0 ? 'Tamat' : ($r['days_left'] <= 90 ? 'Hampir Tamat' : 'Aktif');
    return ['pending' => 'Menunggu', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan'][$r['status']];
};
$org = kew_org();
$qs = fn($j) => 'laporan.php?' . http_build_query(['jenis' => $j, 'dari' => substr($dari, 0, 7), 'hingga' => substr($hingga, 0, 7)] + ($lokasi ? ['lokasi' => $lokasi] : []));

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Laporan', 'Jana dan cetak laporan rasmi sistem eSewaan MBAS.'); ?>

<div class="row g-4 mb-4 no-print">
    <?php foreach ($JENIS as $k => [$icon, $t, $d]): ?>
        <div class="col-sm-6 col-xl-3">
            <a href="<?= e($qs($k)) ?>" class="stat-card h-100 text-decoration-none <?= $k === $jenis ? 'accent-blue' : '' ?>" style="color:inherit"<?= $k === $jenis ? ' aria-current="page"' : '' ?>>
                <div class="stat-icon"><i class="bi <?= $icon ?>"></i></div>
                <div><div class="fw-bold"><?= e($t) ?></div><div class="stat-note mt-1"><?= e($d) ?></div></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<form class="card-mbas mb-4 no-print" method="get" action="laporan.php">
    <div class="card-head"><div><h2>Parameter Laporan</h2><div class="sub">Pilih tempoh dan skop laporan</div></div></div>
    <div class="card-body-mbas">
        <div class="row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label" for="lp-jenis">Jenis Laporan</label><select class="form-select" id="lp-jenis" name="jenis"><?php foreach ($JENIS as $k => [, $t]) echo '<option value="' . $k . '"' . ($k === $jenis ? ' selected' : '') . '>' . e($t) . '</option>'; ?></select></div>
            <div class="col-md-2"><label class="form-label" for="lp-dari">Dari</label><input type="month" class="form-control" id="lp-dari" name="dari" value="<?= substr($dari, 0, 7) ?>"></div>
            <div class="col-md-2"><label class="form-label" for="lp-hingga">Hingga</label><input type="month" class="form-control" id="lp-hingga" name="hingga" value="<?= substr($hingga, 0, 7) ?>"></div>
            <div class="col-md-2"><label class="form-label" for="lp-lokasi">Lokasi</label><select class="form-select" id="lp-lokasi" name="lokasi"><option value="">Semua Lokasi</option><?php foreach ($locations as $l) echo '<option value="' . (int)$l['id'] . '"' . ($lokasi === (int)$l['id'] ? ' selected' : '') . '>' . e($l['name']) . '</option>'; ?></select></div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-mbas flex-fill"><i class="bi bi-play-fill"></i> Jana</button>
                <button type="button" class="btn btn-outline-mbas" onclick="window.print()" title="Cetak"><i class="bi bi-printer"></i></button>
                <button type="button" class="btn btn-outline-mbas" onclick="window.print()" title="PDF — pilih &quot;Simpan sebagai PDF&quot; dalam dialog cetak"><i class="bi bi-file-earmark-pdf"></i></button>
            </div>
        </div>
    </div>
</form>

<!-- Pratonton laporan rasmi -->
<div class="doc" style="max-width:100%">
    <div class="doc-header">
        <?= mbas_logo('md') ?>
        <div class="doc-org">
            <h2><?= e($org['name']) ?></h2>
            <p>Sistem eSewaan MBAS<br><?= nl2br(e($org['address'])) ?></p>
        </div>
        <div class="doc-title">
            <h3><?= e(mb_strtoupper($JENIS[$jenis][1])) ?></h3>
            <span><?= e($tempohNote) ?><?= $lokName ? ' · ' . e($lokName) : '' ?></span>
        </div>
    </div>
    <div class="doc-body">
        <div class="table-responsive">
        <?php if ($jenis === 'kutipan'): ?>
            <table class="table table-mbas">
                <thead><tr><th>Lokasi</th><th class="text-center">Premis Disewa</th><th class="text-end">Bil (RM)</th><th class="text-end">Kutipan (RM)</th><th class="text-end">Tertunggak (RM)</th><th class="text-end">% Kutipan</th></tr></thead>
                <tbody>
                <?php $tb = $tk = $tp = 0;
                if (!$data): ?><tr class="table-empty"><td colspan="6">Tiada bil dalam tempoh ini.</td></tr><?php endif;
                foreach ($data as $d): $tb += $d['bil']; $tk += $d['kutipan']; $tp += $d['premis']; ?>
                    <tr>
                        <td class="cell-main"><?= e($d['name']) ?></td>
                        <td class="text-center"><?= (int)$d['premis'] ?></td>
                        <td class="text-end"><?= number_format($d['bil'], 2) ?></td>
                        <td class="text-end fw-bold"><?= number_format($d['kutipan'], 2) ?></td>
                        <td class="text-end"><?= number_format($d['bil'] - $d['kutipan'], 2) ?></td>
                        <td class="text-end"><?= $d['bil'] > 0 ? number_format($d['kutipan'] / $d['bil'] * 100, 1) : '0.0' ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr style="background:var(--mbas-light)">
                    <th class="py-3 ps-3">JUMLAH</th><th class="text-center"><?= $tp ?></th><th class="text-end"><?= number_format($tb, 2) ?></th>
                    <th class="text-end text-mbas"><?= number_format($tk, 2) ?></th><th class="text-end"><?= number_format($tb - $tk, 2) ?></th>
                    <th class="text-end pe-3"><?= $tb > 0 ? number_format($tk / $tb * 100, 1) : '0.0' ?>%</th>
                </tr></tfoot>
            </table>
        <?php elseif ($jenis === 'tunggakan'): ?>
            <table class="table table-mbas">
                <thead><tr><th>No. Akaun</th><th>Perniagaan / Pemilik</th><th>Premis</th><th class="text-center">Bil</th><th>Tertunggak Sejak</th><th>Notis Terakhir</th><th class="text-end">Baki (RM)</th></tr></thead>
                <tbody>
                <?php $tt = 0; if (!$data): ?><tr class="table-empty"><td colspan="7">Tiada akaun tertunggak.</td></tr><?php endif;
                foreach ($data as $a): $tt += $a['balance']; ?>
                    <tr>
                        <td class="mono"><?= e($a['account_no']) ?></td>
                        <td><div class="cell-main"><?= e($a['business_name'] ?: '—') ?></div><div class="cell-sub"><?= e($a['owner_name']) ?></div></td>
                        <td><?= e($a['lot_no'] . ', ' . $a['location_name']) ?></td>
                        <td class="text-center fw-bold <?= $a['months'] > 3 ? 'text-danger' : '' ?>"><?= (int)$a['months'] ?></td>
                        <td><?= kew_date($a['oldest_due']) ?></td>
                        <td class="small"><?= $a['last_notice'] ? e(KEW_NOTICE_LEVEL[$a['last_notice']]) . ' · ' . kew_date($a['last_notice_at']) : '—' ?></td>
                        <td class="text-end fw-bold"><?= number_format($a['balance'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr style="background:var(--mbas-light)"><th class="py-3 ps-3" colspan="3">JUMLAH (<?= count($data) ?> akaun)</th><th class="text-center"><?= array_sum(array_column($data, 'months')) ?></th><th colspan="2"></th><th class="text-end text-mbas pe-3"><?= number_format($tt, 2) ?></th></tr></tfoot>
            </table>
        <?php elseif ($jenis === 'penghunian'): ?>
            <table class="table table-mbas">
                <thead><tr><th>Lokasi</th><th class="text-center">Jumlah Premis</th><th class="text-center">Disewa</th><th class="text-center">Kosong</th><th class="text-center">Penyelenggaraan</th><th class="text-center">Tidak Aktif</th><th class="text-end">% Penghunian</th></tr></thead>
                <tbody>
                <?php $T = ['j' => 0, 'd' => 0, 'k' => 0, 's' => 0, 'x' => 0];
                foreach ($data as $d):
                    $kos = max(0, $d['jumlah'] - $d['disewa'] - $d['selenggara'] - $d['tidak_aktif']);
                    $T['j'] += $d['jumlah']; $T['d'] += $d['disewa']; $T['k'] += $kos; $T['s'] += $d['selenggara']; $T['x'] += $d['tidak_aktif']; ?>
                    <tr>
                        <td class="cell-main"><?= e($d['name']) ?></td>
                        <td class="text-center"><?= (int)$d['jumlah'] ?></td>
                        <td class="text-center fw-bold"><?= (int)$d['disewa'] ?></td>
                        <td class="text-center"><?= $kos ?></td>
                        <td class="text-center"><?= (int)$d['selenggara'] ?></td>
                        <td class="text-center"><?= (int)$d['tidak_aktif'] ?></td>
                        <td class="text-end"><?= $d['jumlah'] > 0 ? number_format($d['disewa'] / $d['jumlah'] * 100, 1) : '0.0' ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr style="background:var(--mbas-light)">
                    <th class="py-3 ps-3">JUMLAH</th><th class="text-center"><?= $T['j'] ?></th><th class="text-center text-mbas"><?= $T['d'] ?></th><th class="text-center"><?= $T['k'] ?></th>
                    <th class="text-center"><?= $T['s'] ?></th><th class="text-center"><?= $T['x'] ?></th><th class="text-end pe-3"><?= $T['j'] > 0 ? number_format($T['d'] / $T['j'] * 100, 1) : '0.0' ?>%</th>
                </tr></tfoot>
            </table>
        <?php else:
            $cnt = array_count_values(array_map($rentalState, $data)); ?>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach (['Aktif', 'Hampir Tamat', 'Menunggu', 'Tamat', 'Ditamatkan'] as $s): ?><span class="chip"><?= e($s) ?>: <strong><?= (int)($cnt[$s] ?? 0) ?></strong></span><?php endforeach; ?>
            </div>
            <table class="table table-mbas">
                <thead><tr><th>No. Perjanjian</th><th>Perniagaan / Pemilik</th><th>Premis</th><th>Tempoh</th><th class="text-end">Sewa (RM)</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$data): ?><tr class="table-empty"><td colspan="6">Tiada perjanjian dalam tempoh ini.</td></tr><?php endif;
                foreach ($data as $r): ?>
                    <tr>
                        <td class="mono"><?= e($r['agreement_no']) ?><div class="cell-sub"><?= e($r['account_no']) ?></div></td>
                        <td><div class="cell-main"><?= e($r['business_name'] ?: '—') ?></div><div class="cell-sub"><?= e($r['full_name']) ?></div></td>
                        <td><?= e($r['code'] . ' · ' . $r['lot_no'] . ', ' . $r['location_name']) ?></td>
                        <td class="small"><?= kew_date($r['start_date']) ?> – <?= kew_date($r['end_date']) ?></td>
                        <td class="text-end"><?= number_format($r['monthly_rent'], 2) ?></td>
                        <td><?= status_badge($rentalState($r)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        </div>
    </div>
    <div class="doc-footer">
        <span>Disediakan oleh: <?= e($USER['name']) ?></span>
        <span>Tarikh dijana: <?= date('d/m/Y H:i') ?></span>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
