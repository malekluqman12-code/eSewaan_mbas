<?php
$PAGE = 'portal'; $TITLE = 'Dashboard Saya'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/dash_data.php';

/* ---- Dashboard Pemilik (pangkalan data, BACA SAHAJA) ----
 * Semua rekod dihadkan kepada pemilik yang sedang log masuk (owners.user_id = pengguna semasa).
 */
const PORTAL_KATEGORI = ['kedai' => 'Kedai', 'gerai' => 'Gerai', 'restoran' => 'Restoran', 'kiosk' => 'Kiosk'];

$owner = db_row('SELECT id, full_name FROM owners WHERE user_id = ?', [(int)$USER['uid']]);
$oid = $owner ? (int)$owner['id'] : 0;

// Sewaan utama: sewaan aktif yang meliputi hari ini, kemudian sewaan aktif lain, kemudian yang terkini.
$R = $oid ? db_row("SELECT r.*, p.code, p.lot_no, p.category, p.size_desc, l.name AS location
                      FROM rentals r JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                     WHERE r.owner_id = ?
                     ORDER BY (r.status = 'active' AND r.start_date <= CURDATE() AND r.end_date >= CURDATE()) DESC,
                              (r.status = 'active') DESC, r.end_date DESC
                     LIMIT 1", [$oid]) : null;

$bills = $oid ? db_run("SELECT b.bill_no, b.bill_month, b.due_date, b.late_charge, " . DASH_SQL_BALANCE . " AS balance,
                               (b.due_date < CURDATE()) AS overdue
                          FROM rental_bills b JOIN rentals r ON r.id = b.rental_id
                         WHERE r.owner_id = ? AND b.status IN ('unpaid', 'partial')
                         ORDER BY b.bill_month", [$oid])->fetchAll() : [];
$bills = array_values(array_filter($bills, fn($b) => (float)$b['balance'] > 0));
$overdue = array_values(array_filter($bills, fn($b) => $b['overdue']));
$upcoming = array_values(array_filter($bills, fn($b) => !$b['overdue']));
$arrears = array_sum(array_map(fn($b) => (float)$b['balance'], $overdue));

$year = date('Y');
$paidYear = $oid ? (float)db_value("SELECT IFNULL(SUM(py.amount), 0) FROM payments py JOIN rentals r ON r.id = py.rental_id
                                     WHERE r.owner_id = ? AND py.status = 'successful' AND YEAR(py.paid_at) = ?", [$oid, $year]) : 0;
$billsYear = $oid ? db_row("SELECT COUNT(*) AS n, SUM(b.status = 'paid') AS paid FROM rental_bills b JOIN rentals r ON r.id = b.rental_id
                             WHERE r.owner_id = ? AND YEAR(b.bill_month) = ? AND b.status <> 'cancelled'", [$oid, $year]) : ['n' => 0, 'paid' => 0];
$review = $oid ? db_row("SELECT COALESCE(py.paid_at, py.created_at) AS dated FROM payments py JOIN rentals r ON r.id = py.rental_id
                          WHERE r.owner_id = ? AND py.status IN ('pending', 'under_review') ORDER BY py.created_at DESC LIMIT 1", [$oid]) : null;
$payments = $oid ? dash_bayaran_terkini(4, $oid) : [];

/** Label status perjanjian, sama seperti Pengurusan Sewaan. */
function portal_rental_label($r)
{
    $today = date('Y-m-d');
    if ($r['status'] === 'active') {
        if ($r['end_date'] < $today) return 'Tamat';
        if ($r['end_date'] <= date('Y-m-d', strtotime('+' . DASH_HAMPIR_HARI . ' days'))) return 'Hampir Tamat';
        return 'Aktif';
    }
    return ['pending' => 'Menunggu', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan'][$r['status']] ?? $r['status'];
}
$rLabel = $R ? portal_rental_label($R) : null;
?>

<?php page_header('Selamat datang, ' . $USER['name'], 'Ringkasan akaun sewaan premis anda bersama MBAS.'); ?>

<?php if (!$R): ?>
<div class="card-mbas mb-4">
    <div class="empty-state">
        <i class="bi bi-shop"></i>
        <h2 class="h5 fw-bold mt-3" style="color:var(--mbas-text)">Tiada premis berdaftar</h2>
        <p class="mb-0">Akaun anda belum dipautkan kepada sebarang perjanjian sewaan premis.<br>Sila hubungi kaunter Jabatan Perbendaharaan MBAS untuk maklumat lanjut.</p>
    </div>
</div>
<?php else: ?>
<div class="row g-4 mb-4">
    <div class="col-xl-7">
        <div class="hero-bill h-100">
            <div class="position-relative" style="z-index:1">
                <div class="lbl">Jumlah Perlu Dibayar</div>
                <?php if ($overdue): ?>
                    <div class="amt"><?= rm($arrears) ?></div>
                    <span class="due"><i class="bi bi-exclamation-circle"></i> Tunggakan bil <?= e(implode(', ', array_map(fn($b) => dash_bulan($b['bill_month']), $overdue))) ?><?= array_sum(array_column($overdue, 'late_charge')) > 0 ? ' (termasuk caj lewat)' : '' ?></span>
                <?php elseif ($upcoming): ?>
                    <div class="amt"><?= rm($upcoming[0]['balance']) ?></div>
                    <span class="due"><i class="bi bi-calendar-event"></i> Bil <?= e(dash_bulan($upcoming[0]['bill_month'])) ?> · akhir <?= date('d/m/Y', strtotime($upcoming[0]['due_date'])) ?></span>
                <?php else: ?>
                    <div class="amt"><?= rm(0) ?></div>
                    <span class="due"><i class="bi bi-check2-circle"></i> Tiada bil tertunggak</span>
                <?php endif; ?>
                <?php if ($review): ?>
                    <div class="small mt-3" style="color:rgba(255,255,255,.8)">Bukti bayaran anda bertarikh <?= date('d/m/Y', strtotime($review['dated'])) ?> sedang disemak oleh pihak MBAS.</div>
                <?php endif; ?>
                <div class="d-flex gap-2 flex-wrap mt-4">
                    <a href="bayar.php" class="btn btn-white"><i class="bi bi-credit-card"></i> Bayar Sekarang</a>
                    <a href="bil.php" class="btn btn-ghost"><i class="bi bi-receipt"></i> Lihat Bil</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card-mbas h-100">
            <div class="card-head">
                <div><h2>Premis Saya</h2><div class="sub"><?= e($R['business_name']) ?></div></div>
                <?= status_badge($R['status'] === 'active' && $rLabel !== 'Tamat' ? 'Aktif' : $rLabel) ?>
            </div>
            <div class="card-body-mbas">
                <div class="d-flex gap-3 align-items-center mb-3">
                    <div class="stat-icon"><i class="bi bi-shop"></i></div>
                    <div><div class="fw-bold"><?= e($R['lot_no']) ?>, <?= e($R['location']) ?></div><div class="small text-muted"><?= e(PORTAL_KATEGORI[$R['category']] ?? $R['category']) ?><?= $R['size_desc'] ? ' · ' . e($R['size_desc']) : '' ?></div></div>
                </div>
                <dl class="info-grid mb-0">
                    <div><dt>Sewa Bulanan</dt><dd><?= rm($R['monthly_rent']) ?></dd></div>
                    <div><dt>No. Akaun</dt><dd class="mono text-mbas"><?= e($R['account_no']) ?></dd></div>
                    <div><dt>Perjanjian Tamat</dt><dd><?= date('d/m/Y', strtotime($R['end_date'])) ?></dd></div>
                    <div><dt>Status Perjanjian</dt><dd><?= status_badge($rLabel) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="stat-grid">
    <?= $upcoming
        ? stat_card('Bil Seterusnya', rm($upcoming[0]['balance']), 'bi-calendar-event', dash_bulan($upcoming[0]['bill_month']) . ' · akhir ' . date('d/m/Y', strtotime($upcoming[0]['due_date'])))
        : stat_card('Bil Seterusnya', '—', 'bi-calendar-event', 'Tiada bil baharu') ?>
    <?= stat_card('Dibayar Tahun ' . $year, rm($paidYear), 'bi-check2-circle', (int)$billsYear['paid'] . ' daripada ' . (int)$billsYear['n'] . ' bulan') ?>
    <?= stat_card('Tunggakan', rm($arrears), 'bi-exclamation-triangle', $overdue ? count($overdue) . ' bil tertunggak' : 'Tiada tunggakan', 'red') ?>
</div>

<?php if (in_array($rLabel, ['Hampir Tamat', 'Tamat'], true)): ?>
<div class="alert-mbas warn mb-4">
    <i class="bi bi-hourglass-split"></i>
    <div>Perjanjian sewaan <strong><?= e($R['agreement_no']) ?></strong> <?= $rLabel === 'Tamat' ? 'telah tamat pada' : 'akan tamat pada' ?> <strong><?= date('d/m/Y', strtotime($R['end_date'])) ?></strong>. Sila hubungi Jabatan Penilaian &amp; Pengurusan Harta MBAS untuk pembaharuan.</div>
</div>
<?php endif; ?>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card-mbas">
            <div class="card-head">
                <div><h2>Pembayaran Terkini</h2><div class="sub">Rekod pembayaran dan status semakan</div></div>
                <a href="sejarah-saya.php" class="btn btn-light-mbas btn-sm">Lihat Semua <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-mbas">
                    <thead><tr><th>Rujukan</th><th>Tarikh</th><th>Bil</th><th class="text-end">Amaun</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($payments as $py): ?>
                        <tr>
                            <td class="mono"><?= e(dash_pay_label($py)) ?></td>
                            <td class="text-muted"><?= dash_pay_date($py) ?></td>
                            <td><div class="cell-main"><?= e(dash_bil_label($py['bill_months'], false)) ?></div><div class="cell-sub"><?= e(dash_pay_method($py)) ?></div></td>
                            <td class="text-end fw-bold"><?= rm($py['amount']) ?></td>
                            <td><?= status_badge(DASH_PAY_STATUS[$py['status']] ?? $py['status']) ?></td>
                            <td></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$payments): ?>
                        <tr class="table-empty"><td colspan="6">Tiada rekod pembayaran.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Akses Pantas</h2></div></div>
            <?php foreach ([
                ['bi-credit-card', 'Buat Pembayaran', 'FPX, DuitNow QR atau pindahan bank', 'bayar.php'],
                ['bi-cloud-upload', 'Muat Naik Bukti Bayaran', 'Untuk bayaran melalui bank', 'bayar.php#bukti'],
                ['bi-receipt', 'Resit Saya', 'Muat turun & cetak resit rasmi', 'sejarah-saya.php'],
                ['bi-person-circle', 'Kemaskini Profil', 'No. telefon & e-mel', 'profil.php'],
            ] as [$ic, $t, $m, $href]): ?>
                <a href="<?= $href ?>" class="list-row text-decoration-none" style="color:inherit">
                    <span class="stat-icon" style="width:40px;height:40px;font-size:1rem"><i class="bi <?= $ic ?>"></i></span>
                    <div class="grow"><div class="title"><?= e($t) ?></div><div class="meta"><?= e($m) ?></div></div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
