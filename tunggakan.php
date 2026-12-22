<?php
/**
 * Tunggakan (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `tunggakan`.
 * Akaun bertunggak = bil Belum Bayar / Separa yang melepasi tarikh akhir dengan baki > 0.
 * GET: q, tempoh (1 | 2-3 | 3+), notis (tiada | 1 | 2 | final).
 * POST aksi=notis (CSRF): rekod notis peringatan (arrears_notices) bagi akaun dipilih + notifikasi pemilik (jika notif_auto).
 */
$PAGE = 'tunggakan'; $TITLE = 'Tunggakan';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'tunggakan');
require_once __DIR__ . '/includes/kewangan.php';

const TG_PER_PAGE = 15;
const TG_TEMPOH = ['1' => '1 bulan', '2-3' => '2 – 3 bulan', '3+' => '> 3 bulan'];
const TG_NOTIS = ['tiada' => 'Belum dihantar', '1' => 'Notis 1', '2' => 'Notis 2', 'final' => 'Notis Akhir'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['rental'] ?? [])))));
    $level = $_POST['tahap'] ?? '';
    $channel = $_POST['saluran'] ?? '';
    if (($_POST['aksi'] ?? '') !== 'notis') {
        set_flash('Tindakan tidak sah.', false);
    } elseif (!$ids) {
        set_flash('Sila pilih sekurang-kurangnya satu akaun tertunggak.', false);
    } elseif (!isset(KEW_NOTICE_LEVEL[$level]) || !isset(KEW_NOTICE_CHANNEL[$channel])) {
        set_flash('Sila pilih jenis notis dan saluran penghantaran.', false);
    } else {
        $sent = []; $skip = [];
        foreach ($ids as $rid) {
            try { [, $a] = kew_send_notice($rid, $level, $channel); $sent[] = $a['account_no']; }
            catch (DomainException $e) { $skip[] = $rid; }
        }
        $msg = $sent ? t(KEW_NOTICE_LEVEL[$level]) . ' (' . t(KEW_NOTICE_CHANNEL[$channel]) . ') telah direkodkan bagi ' . count($sent) . ' akaun: ' . e(implode(', ', $sent)) . '.' : 'Tiada notis dihantar.';
        if ($skip) $msg .= ' ' . count($skip) . ' akaun dilangkau kerana tiada tunggakan.';
        set_flash($msg, (bool)$sent);
    }
    header('Location: tunggakan.php'); exit;
}

$all = kew_arrears();
$f = ['q' => trim((string)($_GET['q'] ?? '')), 'tempoh' => isset(TG_TEMPOH[$_GET['tempoh'] ?? '']) ? $_GET['tempoh'] : '',
      'notis' => isset(TG_NOTIS[$_GET['notis'] ?? '']) ? $_GET['notis'] : ''];
$rows = array_values(array_filter($all, function ($a) use ($f) {
    $m = (int)$a['months'];
    if ($f['tempoh'] === '1' && $m !== 1) return false;
    if ($f['tempoh'] === '2-3' && ($m < 2 || $m > 3)) return false;
    if ($f['tempoh'] === '3+' && $m <= 3) return false;
    if ($f['notis'] === 'tiada' && $a['last_notice'] !== null) return false;
    if ($f['notis'] && $f['notis'] !== 'tiada' && $a['last_notice'] !== $f['notis']) return false;
    if ($f['q'] === '') return true;
    $hay = mb_strtolower(implode(' ', [$a['account_no'], $a['agreement_no'], $a['business_name'], $a['owner_name'], $a['premise_code'], $a['lot_no'], $a['location_name']]));
    return mb_strpos($hay, mb_strtolower($f['q'])) !== false;
}));

// Statistik
$sumAll = array_sum(array_column($all, 'balance'));
$over3 = count(array_filter($all, fn($a) => $a['months'] > 3));
$collect = function ($first) {
    return (float)db_value("SELECT COALESCE(SUM(a.amount), 0) FROM payment_allocations a JOIN payments py ON py.id = a.payment_id
                             JOIN rental_bills b ON b.id = a.bill_id
                            WHERE py.status = 'successful' AND py.paid_at >= ? AND py.paid_at < ? + INTERVAL 1 MONTH AND b.due_date < DATE(py.paid_at)",
                           [$first, $first]);
};
$thisM = date('Y-m-01'); $kutip = $collect($thisM); $kutipLalu = $collect(date('Y-m-01', strtotime('first day of last month')));
$trend = $kutipLalu > 0 ? round(($kutip - $kutipLalu) / $kutipLalu * 100) : null;
$trendNote = $trend === null ? 'bulan ini' : '<span class="' . ($trend >= 0 ? 'trend-up' : 'trend-down') . '"><i class="bi bi-arrow-' . ($trend >= 0 ? 'up' : 'down') . '-short"></i>' . abs($trend) . '%</span> berbanding bulan lalu';

$total = count($rows);
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / TG_PER_PAGE)));
$rows = array_slice($rows, ($page - 1) * TG_PER_PAGE, TG_PER_PAGE);

// Penyata (bil tertunggak + notis) bagi akaun yang dipaparkan
$stmt = [];
if ($rows) {
    $ids = array_column($rows, 'rental_id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (kew_bills("b.rental_id IN ($in) AND b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE()", $ids, 'b.bill_month') as $b) {
        if ($b['balance'] <= 0.004) continue;
        $stmt[$b['rental_id']]['bil'][] = ['no' => $b['bill_no'], 'bulan' => kew_month_label($b['bill_month']), 'akhir' => kew_date($b['due_date']),
                                           'jumlah' => rm($b['total']), 'bayar' => rm($b['paid']), 'baki' => rm($b['balance'])];
    }
    foreach (db_run("SELECT n.rental_id, n.notice_level, n.channel, n.amount_due, n.sent_at, u.name FROM arrears_notices n LEFT JOIN users u ON u.id = n.sent_by
                      WHERE n.rental_id IN ($in) ORDER BY n.sent_at DESC", $ids) as $n) {
        $stmt[$n['rental_id']]['notis'][] = ['tahap' => t(KEW_NOTICE_LEVEL[$n['notice_level']]), 'saluran' => t(KEW_NOTICE_CHANNEL[$n['channel']]),
                                             'amaun' => rm($n['amount_due']), 'tarikh' => kew_datetime($n['sent_at']), 'oleh' => $n['name'] ?: '—'];
    }
}
$nextLevel = ['' => '1', '1' => '2', '2' => 'final', 'final' => 'final'];
$canPay = can('pembayaran');

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Tunggakan', 'Akaun sewaan yang mempunyai baki tertunggak.',
    '<button type="button" class="btn btn-outline-mbas" onclick="window.print()"><i class="bi bi-file-earmark-pdf"></i> Senarai Tunggakan</button>'
  . '<button type="button" class="btn btn-mbas" data-notis-pukal><i class="bi bi-send"></i> Hantar Notis Peringatan</button>'); ?>

<?= flash() ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Tunggakan', rm($sumAll), 'bi-cash-coin', '', 'red') ?>
    <?= stat_card('Akaun Tertunggak', number_format(count($all)), 'bi-people') ?>
    <?= stat_card('Melebihi 3 Bulan', number_format($over3), 'bi-exclamation-octagon', 'Perlu tindakan penguatkuasaan', 'red') ?>
    <?= stat_card('Kutipan Tunggakan (' . mb_substr(KEW_BULAN[(int)date('n')], 0, 3) . ')', rm($kutip), 'bi-arrow-repeat', $trendNote) ?>
</div>

<div class="alert-mbas warn mb-4">
    <i class="bi bi-info-circle-fill"></i>
    <div>Akaun dengan tunggakan melebihi <strong>3 bulan</strong> akan dirujuk kepada Jabatan Penguatkuasaan mengikut prosedur MBAS.</div>
</div>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="tunggakan.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i><input type="search" class="form-control" name="q" value="<?= e($f['q']) ?>" placeholder="Cari no. akaun, pemilik atau premis..."></div>
        <select class="form-select" name="tempoh" aria-label="Tempoh Tunggakan">
            <option value="">Tempoh Tunggakan</option>
            <?php foreach (TG_TEMPOH as $k => $v): ?><option value="<?= $k ?>"<?= $f['tempoh'] === (string)$k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" name="notis" aria-label="Status Notis">
            <option value="">Status Notis</option>
            <?php foreach (TG_NOTIS as $k => $v): ?><option value="<?= $k ?>"<?= $f['notis'] === (string)$k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if (array_filter($f)): ?><a href="tunggakan.php" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th><input type="checkbox" class="form-check-input" data-check-all aria-label="Pilih semua"></th><th>No. Akaun</th><th>Perniagaan / Pemilik</th><th>Premis</th><th class="text-center">Bulan</th><th class="text-end">Baki</th><th>Notis</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="9"><i class="bi bi-inbox me-1"></i> <?= array_filter($f) ? 'Tiada rekod sepadan dengan carian atau penapis.' : 'Tiada akaun tertunggak.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $a):
                $info = ['id' => (int)$a['rental_id'], 'akaun' => $a['account_no'], 'nama' => $a['business_name'] ?: $a['owner_name'], 'pemilik' => $a['owner_name'],
                         'baki' => rm($a['balance']), 'bulan' => (int)$a['months'], 'seterusnya' => $nextLevel[$a['last_notice'] ?? ''],
                         'bil' => $stmt[$a['rental_id']]['bil'] ?? [], 'notis' => $stmt[$a['rental_id']]['notis'] ?? []]; ?>
                <tr>
                    <td><input type="checkbox" class="form-check-input" data-pick value="<?= (int)$a['rental_id'] ?>" aria-label="Pilih <?= e($a['account_no']) ?>"></td>
                    <td class="mono"><?= e($a['account_no']) ?></td>
                    <td><div class="cell-main"><?= e($a['business_name'] ?: '—') ?></div><div class="cell-sub"><?= e($a['owner_name']) ?></div></td>
                    <td><?= e($a['lot_no'] . ', ' . $a['location_name']) ?></td>
                    <td class="text-center fw-bold <?= $a['months'] > 3 ? 'text-danger' : '' ?>"><?= (int)$a['months'] ?></td>
                    <td class="text-end fw-bold"><?= rm($a['balance']) ?></td>
                    <td class="small"><?= $a['last_notice'] ? e(KEW_NOTICE_LEVEL[$a['last_notice']]) . '<div class="cell-sub">' . kew_date($a['last_notice_at']) . '</div>' : '—' ?></td>
                    <td><?= status_badge(kew_arrears_state($a['months'])) ?></td>
                    <td><div class="row-actions">
                        <button type="button" class="btn-icon" title="Lihat penyata" data-penyata="<?= e(json_encode($info)) ?>"><i class="bi bi-file-text"></i></button>
                        <button type="button" class="btn-icon" title="Hantar notis" data-notis="<?= e(json_encode($info)) ?>"><i class="bi bi-envelope"></i></button>
                        <?php if ($canPay): ?><a class="btn-icon" title="Terima bayaran" href="pembayaran.php?rekod=<?= (int)$a['rental_id'] ?>"><i class="bi bi-cash"></i></a><?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, TG_PER_PAGE) ?>
</div>

<!-- Modal Penyata -->
<div class="modal fade" id="modalPenyata" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="border-color:var(--mbas-border)">
                <h5 class="modal-title fw-bold">Penyata Tunggakan — <span data-f="akaun"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <dl class="info-grid mb-3">
                    <div><dt>Perniagaan</dt><dd data-f="nama"></dd></div>
                    <div><dt>Pemilik</dt><dd data-f="pemilik"></dd></div>
                    <div><dt>Bil Tertunggak</dt><dd data-f="bulan"></dd></div>
                    <div><dt>Jumlah Baki</dt><dd class="fw-bold" data-f="baki"></dd></div>
                </dl>
                <div class="table-responsive mb-3">
                    <table class="table table-sm small mb-0">
                        <thead><tr><th>Bil</th><th>Tarikh Akhir</th><th class="text-end">Amaun</th><th class="text-end">Dibayar</th><th class="text-end">Baki</th></tr></thead>
                        <tbody data-bil></tbody>
                    </table>
                </div>
                <h6 class="fw-bold small mb-2">Sejarah Notis</h6>
                <div class="table-responsive">
                    <table class="table table-sm small mb-0">
                        <thead><tr><th>Notis</th><th>Saluran</th><th class="text-end">Amaun</th><th>Tarikh</th><th>Oleh</th></tr></thead>
                        <tbody data-notis-list></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer" style="border-color:var(--mbas-border)">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Hantar Notis -->
<div class="modal fade" id="modalNotis" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="tunggakan.php" id="formNotis">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="notis">
                <div data-ids></div>
                <div class="modal-header" style="border-color:var(--mbas-border)">
                    <h5 class="modal-title fw-bold">Hantar Notis Peringatan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="small mb-3" data-target-text></p>
                    <div class="mb-3">
                        <label class="form-label" for="nt-tahap">Jenis Notis</label>
                        <select class="form-select" id="nt-tahap" name="tahap"><?php foreach (KEW_NOTICE_LEVEL as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select>
                    </div>
                    <div>
                        <label class="form-label" for="nt-saluran">Saluran</label>
                        <select class="form-select" id="nt-saluran" name="saluran"><?php foreach (KEW_NOTICE_CHANNEL as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select>
                    </div>
                    <div class="small text-muted mt-3">Notis direkodkan dalam sistem. Pemilik yang mempunyai akaun portal turut menerima notifikasi jika notifikasi automatik diaktifkan.</div>
                </div>
                <div class="modal-footer" style="border-color:var(--mbas-border)">
                    <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-mbas"><i class="bi bi-send"></i> Hantar Notis</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
    var all = document.querySelector('[data-check-all]'), picks = document.querySelectorAll('[data-pick]');
    if (all) all.addEventListener('change', function () { picks.forEach(function (c) { c.checked = all.checked; }); });
    var pEl = document.getElementById('modalPenyata'), pModal = bootstrap.Modal.getOrCreateInstance(pEl);
    document.querySelectorAll('[data-penyata]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = JSON.parse(b.getAttribute('data-penyata'));
            pEl.querySelectorAll('[data-f]').forEach(function (n) { n.textContent = d[n.getAttribute('data-f')]; });
            pEl.querySelector('[data-bil]').innerHTML = d.bil.map(function (x) { return '<tr><td><div class="fw-semibold">' + esc(x.bulan) + '</div><div class="text-muted mono">' + esc(x.no) + '</div></td><td>' + esc(x.akhir) + '</td><td class="text-end">' + esc(x.jumlah) + '</td><td class="text-end">' + esc(x.bayar) + '</td><td class="text-end fw-bold">' + esc(x.baki) + '</td></tr>'; }).join('');
            pEl.querySelector('[data-notis-list]').innerHTML = d.notis.length ? d.notis.map(function (x) { return '<tr><td>' + esc(x.tahap) + '</td><td>' + esc(x.saluran) + '</td><td class="text-end">' + esc(x.amaun) + '</td><td>' + esc(x.tarikh) + '</td><td>' + esc(x.oleh) + '</td></tr>'; }).join('')
                : '<tr><td colspan="5" class="text-muted">' + mbasT('Belum ada notis dihantar.') + '</td></tr>';
            pModal.show();
        });
    });
    var nEl = document.getElementById('modalNotis'), nModal = bootstrap.Modal.getOrCreateInstance(nEl), form = document.getElementById('formNotis');
    function openNotis(ids, text, level) {
        form.querySelector('[data-ids]').innerHTML = ids.map(function (id) { return '<input type="hidden" name="rental[]" value="' + parseInt(id, 10) + '">'; }).join('');
        nEl.querySelector('[data-target-text]').textContent = text;
        if (level) form.elements.tahap.value = level;
        nModal.show();
    }
    document.querySelectorAll('[data-notis]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = JSON.parse(b.getAttribute('data-notis'));
            openNotis([d.id], mbasT('Akaun') + ' ' + d.akaun + ' — ' + d.nama + ' (' + mbasT('baki') + ' ' + d.baki + ')', d.seterusnya);
        });
    });
    document.querySelector('[data-notis-pukal]').addEventListener('click', function () {
        var ids = Array.from(picks).filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
        if (!ids.length) { mbasToast(mbasT('Sila tandakan sekurang-kurangnya satu akaun dalam senarai terlebih dahulu.'), false); return; }
        openNotis(ids, ids.length + ' ' + mbasT('akaun dipilih akan menerima notis.'), '');
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
