<?php
/**
 * Pembayaran Bulanan (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `pembayaran`.
 *
 * GET ?bulan=YYYY-MM&q=&status=  — senarai bil bulan tersebut dengan jumlah dikutip & baki.
 * Tindakan (POST + CSRF):
 *  - aksi=jana  : jana bil bulan dipilih bagi semua sewaan Aktif yang meliputi bulan itu (tiada bil berganda).
 *  - aksi=caj   : kenakan caj lewat (tetapan late_charge_percent) SEKALI bagi bil yang melepasi tarikh akhir.
 *  - aksi=rekod : rekod bayaran kaunter / cek / pindahan bank; bayaran separa dibenarkan; resit dijana.
 * Andaian prototaip — rujuk includes/kewangan.php.
 */
$PAGE = 'pembayaran'; $TITLE = 'Pembayaran Bulanan';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'pembayaran');
require_once __DIR__ . '/includes/kewangan.php';

const PB_PER_PAGE = 15;
const PB_STATUS = ['Dibayar', 'Separa', 'Belum Bayar', 'Tunggakan', 'Dalam Semakan'];

$thisMonth = date('Y-m-01');
$nextMonth = date('Y-m-01', strtotime('first day of next month'));
$bulan = kew_month_param($_GET['bulan'] ?? $_POST['bulan'] ?? '') ?? $thisMonth;
$selfUrl = fn(array $extra = []) => 'pembayaran.php?' . http_build_query(['bulan' => substr($bulan, 0, 7)] + $extra);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'jana') {
            if ($bulan > $nextMonth) throw new DomainException('Bil hanya boleh dijana sehingga bulan hadapan (' . kew_month_label($nextMonth) . ').');
            $made = kew_generate_bills($bulan);
            set_flash($made ? count($made) . ' bil bagi ' . e(kew_month_label($bulan)) . ' telah dijana.'
                            : 'Tiada bil baharu dijana. Semua sewaan aktif bagi ' . e(kew_month_label($bulan)) . ' sudah mempunyai bil.', (bool)$made);
        } elseif ($aksi === 'caj') {
            $n = kew_apply_late_charges();
            set_flash($n ? "Caj lewat " . rtrim(rtrim(number_format(kew_late_percent(), 2), '0'), '.') . "% telah dikenakan kepada $n bil yang melepasi tarikh akhir."
                         : 'Tiada bil yang layak dikenakan caj lewat.', (bool)$n);
        } elseif ($aksi === 'rekod') {
            $rentalId = (int)($_POST['rental_id'] ?? 0);
            $method = $_POST['kaedah'] ?? '';
            $ref = trim((string)($_POST['rujukan'] ?? ''));
            $tarikh = (string)($_POST['tarikh'] ?? '');
            $d = DateTime::createFromFormat('!Y-m-d', $tarikh);
            if (!db_value("SELECT 1 FROM rentals WHERE id = ?", [$rentalId])) throw new DomainException('Sila pilih akaun sewaan.');
            if (!in_array($method, KEW_COUNTER_METHODS, true)) throw new DomainException('Sila pilih kaedah pembayaran.');
            if ($method !== 'counter' && $ref === '') throw new DomainException('Sila masukkan no. rujukan cek / transaksi bank.');
            if (mb_strlen($ref) > 50) throw new DomainException('No. rujukan terlalu panjang (maksimum 50 aksara).');
            if (!$d || $d->format('Y-m-d') !== $tarikh) throw new DomainException('Tarikh bayaran tidak sah.');
            if ($d > new DateTime('today')) throw new DomainException('Tarikh bayaran tidak boleh melebihi tarikh hari ini.');
            if ($d < new DateTime('-1 year')) throw new DomainException('Tarikh bayaran terlalu lama.');
            $alloc = [];
            foreach ((array)($_POST['amaun'] ?? []) as $billId => $amt) {
                if (!in_array((string)$billId, (array)($_POST['bil'] ?? []), true)) continue;
                $amt = trim((string)$amt);
                if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $amt) || (float)$amt <= 0) throw new DomainException('Amaun bayaran mesti nombor positif (contoh: 450.00).');
                $alloc[(int)$billId] = round((float)$amt, 2);
            }
            if (!$alloc) throw new DomainException('Sila pilih sekurang-kurangnya satu bil dan masukkan amaun.');
            $time = $d->format('Y-m-d') === date('Y-m-d') ? date('H:i:s') : '12:00:00';
            [$pid, $rid, $rno] = kew_record_payment($rentalId, $alloc, $method, $ref, $d->format('Y-m-d') . ' ' . $time);
            set_flash('Bayaran ' . rm(array_sum($alloc)) . ' telah direkodkan. Resit <a href="resit.php?id=' . $rid . '" class="fw-bold">' . e($rno) . '</a> telah dijana.');
        } else {
            throw new DomainException('Tindakan tidak sah.');
        }
    } catch (DomainException $e) {
        set_flash(e($e->getMessage()), false);
    }
    header('Location: ' . $selfUrl()); exit;
}

/* ---------- Senarai bil bulan dipilih ---------- */
$q = trim((string)($_GET['q'] ?? ''));
$fStatus = in_array($_GET['status'] ?? '', PB_STATUS, true) ? $_GET['status'] : '';
$all = kew_bills("b.bill_month = ? AND b.status <> 'cancelled'", [$bulan], 'r.account_no');
$bills = array_values(array_filter($all, function ($b) use ($q, $fStatus) {
    if ($fStatus && kew_bill_state($b) !== $fStatus) return false;
    if ($q === '') return true;
    $hay = mb_strtolower(implode(' ', [$b['account_no'], $b['bill_no'], $b['business_name'], $b['owner_name'], $b['premise_code'], $b['lot_no'], $b['location_name']]));
    return mb_strpos($hay, mb_strtolower($q)) !== false;
}));
$stat = ['total' => 0, 'paid' => 0, 'bal' => 0, 'nBal' => 0];
foreach ($all as $b) {
    $stat['total'] += $b['total']; $stat['paid'] += $b['paid'];
    if ($b['balance'] > 0.004) { $stat['bal'] += $b['balance']; $stat['nBal']++; }
}
$total = count($bills);
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / PB_PER_PAGE)));
$bills = array_slice($bills, ($page - 1) * PB_PER_PAGE, PB_PER_PAGE);

// Resit terkini bagi bil yang dipaparkan
$receipt = [];
if ($bills) {
    $ids = array_column($bills, 'id');
    foreach (db_run('SELECT a.bill_id, rc.id, rc.receipt_no FROM payment_allocations a JOIN payments py ON py.id = a.payment_id AND py.status = \'successful\'
                       JOIN receipts rc ON rc.payment_id = py.id AND rc.cancelled_at IS NULL
                      WHERE a.bill_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY rc.issued_at', $ids) as $x) {
        $receipt[$x['bill_id']] = $x;
    }
}

// Pilihan bulan: bulan yang ada bil + bulan semasa & hadapan
$months = array_column(db_run('SELECT DISTINCT bill_month FROM rental_bills ORDER BY bill_month DESC')->fetchAll(), 'bill_month');
$months = array_unique(array_merge([$nextMonth, $thisMonth, $bulan], $months));
rsort($months);

// Akaun dengan bil tertunggak / belum dibayar (untuk borang Rekod Bayaran)
$open = [];
foreach (kew_bills("b.status IN ('unpaid', 'partial')", [], 'r.account_no, b.bill_month') as $b) {
    if ($b['balance'] <= 0.004) continue;
    $rid = (int)$b['rental_id'];
    $open[$rid]['label'] ??= $b['account_no'] . ' — ' . ($b['business_name'] ?: $b['owner_name']) . ' (' . $b['premise_code'] . ')';
    $open[$rid]['bills'][] = ['id' => (int)$b['id'], 'no' => $b['bill_no'], 'bulan' => kew_month_label($b['bill_month']),
                              'baki' => number_format((float)$b['balance'], 2, '.', ''), 'semak' => (bool)$b['in_review'], 'lewat' => $b['due_date'] < date('Y-m-d')];
}
$canGenerate = $bulan <= $nextMonth;

require __DIR__ . '/includes/header.php';

$monthSel = '<form method="get" action="pembayaran.php" class="d-inline"><select class="form-select" style="width:auto" name="bulan" aria-label="Bulan" onchange="this.form.submit()">';
foreach ($months as $m) $monthSel .= '<option value="' . substr($m, 0, 7) . '"' . ($m === $bulan ? ' selected' : '') . '>' . e(kew_month_label($m)) . '</option>';
$monthSel .= '</select></form>';
$actions = $monthSel
    . ($canGenerate ? '<button type="button" class="btn btn-light-mbas" data-post="jana" data-confirm="Jana bil ' . e(kew_month_label($bulan)) . ' bagi semua sewaan aktif yang belum mempunyai bil?"><i class="bi bi-file-earmark-plus"></i> Jana Bil</button>' : '')
    . '<button type="button" class="btn btn-light-mbas" data-post="caj" data-confirm="Kenakan caj lewat ' . e(rtrim(rtrim(number_format(kew_late_percent(), 2), '0'), '.')) . '% kepada semua bil yang melepasi tarikh akhir dan belum dikenakan caj?"><i class="bi bi-exclamation-diamond"></i> Kenakan Caj Lewat</button>'
    . '<button type="button" class="btn btn-mbas" data-rekod><i class="bi bi-plus-lg"></i> Rekod Bayaran</button>';
?>

<?php page_header('Pembayaran Bulanan', 'Rekod dan terima bayaran sewa bulanan premis.', $actions); ?>

<?= flash() ?>

<div class="stat-grid">
    <?= stat_card('Bil Dikeluarkan', rm($stat['total']), 'bi-receipt', number_format(count($all)) . ' akaun · ' . e(kew_month_label($bulan))) ?>
    <?= stat_card('Telah Dikutip', rm($stat['paid']), 'bi-check2-circle', ($stat['total'] > 0 ? number_format($stat['paid'] / $stat['total'] * 100, 1) : '0.0') . '% daripada jumlah bil') ?>
    <?= stat_card('Belum Dibayar', rm($stat['bal']), 'bi-hourglass-split', number_format($stat['nBal']) . ' akaun', 'yellow') ?>
</div>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="pembayaran.php" data-server-filter>
        <input type="hidden" name="bulan" value="<?= e(substr($bulan, 0, 7)) ?>">
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="Cari no. akaun atau premis..."></div>
        <select class="form-select" name="status" aria-label="Status">
            <option value="">Semua Status</option>
            <?php foreach (PB_STATUS as $s): ?><option<?= $fStatus === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if ($q !== '' || $fStatus): ?><a href="<?= e($selfUrl()) ?>" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Akaun</th><th>Premis</th><th>Bulan</th><th class="text-end">Amaun Bil</th><th class="text-end">Dibayar</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$bills): ?>
                <tr class="table-empty"><td colspan="7"><i class="bi bi-inbox me-1"></i>
                    <?= $all ? 'Tiada rekod sepadan dengan carian atau penapis.' : 'Tiada bil bagi ' . e(kew_month_label($bulan)) . ($canGenerate ? '. Klik <strong>Jana Bil</strong> untuk menjana bil bulan ini.' : '.') ?></td></tr>
            <?php endif; ?>
            <?php foreach ($bills as $b): $st = kew_bill_state($b); ?>
                <tr>
                    <td class="mono"><?= e($b['account_no']) ?><div class="cell-sub"><?= e($b['bill_no']) ?></div></td>
                    <td><div class="cell-main"><?= e($b['business_name'] ?: $b['owner_name']) ?></div><div class="cell-sub"><?= e($b['lot_no'] . ', ' . $b['location_name']) ?></div></td>
                    <td><?= e(kew_month_label($b['bill_month'])) ?><div class="cell-sub">Tarikh akhir <?= kew_date($b['due_date']) ?></div></td>
                    <td class="text-end"><?= rm($b['total']) ?><?= (float)$b['late_charge'] > 0 ? '<div class="cell-sub">termasuk caj lewat ' . rm($b['late_charge']) . '</div>' : '' ?></td>
                    <td class="text-end fw-bold"><?= rm($b['paid']) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end">
                        <?php if ($st === 'Dibayar'): ?>
                            <?php if (isset($receipt[$b['id']])): ?><a href="resit.php?id=<?= (int)$receipt[$b['id']]['id'] ?>" class="btn btn-light-mbas btn-sm"><i class="bi bi-receipt"></i> Resit</a><?php endif; ?>
                        <?php else: ?>
                            <button type="button" class="btn btn-mbas btn-sm" data-rekod="<?= (int)$b['rental_id'] ?>" data-bil="<?= (int)$b['id'] ?>"><i class="bi bi-cash"></i> Terima Bayaran</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, PB_PER_PAGE) ?>
</div>

<form method="post" action="pembayaran.php" id="formAksi" class="d-none"><?= csrf_field() ?><input type="hidden" name="aksi"><input type="hidden" name="bulan" value="<?= e(substr($bulan, 0, 7)) ?>"></form>

<!-- Modal Rekod Bayaran -->
<div class="modal fade" id="modalRekod" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="pembayaran.php" id="formRekod" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="rekod">
                <input type="hidden" name="bulan" value="<?= e(substr($bulan, 0, 7)) ?>">
                <div class="modal-header" style="border-color:var(--mbas-border)">
                    <h5 class="modal-title fw-bold">Rekod Bayaran</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <?php if (!$open): ?>
                        <div class="alert-mbas ok"><i class="bi bi-check-circle-fill"></i><div>Tiada bil yang belum dibayar pada masa ini.</div></div>
                    <?php else: ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="rk-akaun">Akaun Sewaan <span class="text-danger">*</span></label>
                            <select class="form-select" id="rk-akaun" name="rental_id" required>
                                <option value="">— Pilih akaun —</option>
                                <?php foreach ($open as $rid => $o): ?><option value="<?= $rid ?>"><?= e($o['label']) ?></option><?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Sila pilih akaun sewaan.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Bil Yang Dibayar <span class="text-danger">*</span></label>
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th style="width:36px"></th><th>Bil</th><th class="text-end">Baki</th><th class="text-end" style="width:160px">Amaun Dibayar (RM)</th></tr></thead>
                                    <tbody data-bills><tr><td colspan="4" class="text-muted small">Pilih akaun untuk memaparkan bil.</td></tr></tbody>
                                </table>
                            </div>
                            <div class="small text-muted mt-1">Bayaran separa dibenarkan: ubah amaun jika pemilik membayar sebahagian sahaja.</div>
                            <div class="invalid-feedback" data-bill-err>Sila pilih sekurang-kurangnya satu bil dengan amaun yang sah.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="rk-kaedah">Kaedah <span class="text-danger">*</span></label>
                            <select class="form-select" id="rk-kaedah" name="kaedah" required>
                                <?php foreach (KEW_COUNTER_METHODS as $m): ?><option value="<?= $m ?>"><?= e(KEW_METHOD[$m]) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="rk-ruj">No. Rujukan <span class="text-danger" data-ref-req style="display:none">*</span></label>
                            <input type="text" class="form-control" id="rk-ruj" name="rujukan" maxlength="50" placeholder="No. cek / transaksi">
                            <div class="invalid-feedback">Sila masukkan no. rujukan cek / transaksi bank.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="rk-tarikh">Tarikh Bayar <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="rk-tarikh" name="tarikh" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                            <div class="invalid-feedback">Sila pilih tarikh yang sah (tidak melebihi hari ini).</div>
                        </div>
                        <div class="col-12"><div class="doc-total p-3 rounded-3" style="background:var(--mbas-bg)"><div><div class="small text-muted fw-semibold">JUMLAH DITERIMA</div><strong data-sum>RM 0.00</strong></div></div></div>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer" style="border-color:var(--mbas-border)">
                    <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button>
                    <?php if ($open): ?><button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan &amp; Jana Resit</button><?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var OPEN = <?= json_encode($open, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var aksi = document.getElementById('formAksi');
    document.querySelectorAll('[data-post]').forEach(function (b) {
        b.addEventListener('click', function () {
            mbasConfirm({ title: b.textContent.trim(), text: b.getAttribute('data-confirm'), yes: mbasT('Ya, Teruskan'), icon: 'bi-check-lg', btn: 'btn-mbas' }, function () {
                aksi.elements.aksi.value = b.getAttribute('data-post'); aksi.submit();
            });
        });
    });
    var el = document.getElementById('modalRekod'), form = document.getElementById('formRekod'), modal = bootstrap.Modal.getOrCreateInstance(el);
    var sel = form.querySelector('#rk-akaun'), tb = form.querySelector('[data-bills]');
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function money(n) { return 'RM ' + (Math.round(n * 100) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function sum() {
        var t = 0; tb.querySelectorAll('input[type=checkbox]:checked').forEach(function (c) { t += parseFloat(form.elements['amaun[' + c.value + ']'].value) || 0; });
        form.querySelector('[data-sum]').textContent = money(t);
    }
    function showBills(rid, pick) {
        var o = OPEN[rid];
        if (!o) { tb.innerHTML = '<tr><td colspan="4" class="text-muted small">' + mbasT('Pilih akaun untuk memaparkan bil.') + '</td></tr>'; sum(); return; }
        tb.innerHTML = o.bills.map(function (b) {
            var on = pick ? String(b.id) === String(pick) : true;
            return '<tr><td><input class="form-check-input" type="checkbox" name="bil[]" value="' + b.id + '"' + (on ? ' checked' : '') + ' aria-label="' + esc(b.no) + '"></td>'
                + '<td><div class="fw-semibold">' + esc(b.bulan) + (b.lewat ? ' <span class="badge-status badge-danger">' + mbasT('Tunggakan') + '</span>' : '') + (b.semak ? ' <span class="badge-status badge-warning">' + mbasT('Dalam Semakan') + '</span>' : '') + '</div><div class="small text-muted mono">' + esc(b.no) + '</div></td>'
                + '<td class="text-end">' + money(parseFloat(b.baki)) + '</td>'
                + '<td><input type="number" class="form-control form-control-sm text-end" name="amaun[' + b.id + ']" value="' + b.baki + '" min="0.01" max="' + b.baki + '" step="0.01"></td></tr>';
        }).join('');
        sum();
    }
    if (sel) {
        sel.addEventListener('change', function () { showBills(sel.value); });
        tb.addEventListener('input', sum); tb.addEventListener('change', sum);
        var kaedah = form.querySelector('#rk-kaedah'), ruj = form.querySelector('#rk-ruj');
        kaedah.addEventListener('change', function () { form.querySelector('[data-ref-req]').style.display = kaedah.value === 'counter' ? 'none' : ''; });
        form.addEventListener('submit', function (ev) {
            var ok = true;
            sel.classList.toggle('is-invalid', !sel.value); ok = ok && !!sel.value;
            var picks = tb.querySelectorAll('input[type=checkbox]:checked'), billOk = picks.length > 0;
            picks.forEach(function (c) {
                var a = form.elements['amaun[' + c.value + ']'], v = parseFloat(a.value), max = parseFloat(a.max);
                var good = v > 0 && v <= max + 0.001 && /^\d+(\.\d{1,2})?$/.test(a.value);
                a.classList.toggle('is-invalid', !good); billOk = billOk && good;
            });
            form.querySelector('[data-bill-err]').classList.toggle('d-block', !billOk); ok = ok && billOk;
            var needRef = kaedah.value !== 'counter' && !ruj.value.trim();
            ruj.classList.toggle('is-invalid', needRef); ok = ok && !needRef;
            var t = form.querySelector('#rk-tarikh'), tOk = t.value && t.value <= t.max;
            t.classList.toggle('is-invalid', !tOk); ok = ok && tOk;
            if (!ok) ev.preventDefault();
        });
    }
    document.querySelectorAll('[data-rekod]').forEach(function (b) {
        b.addEventListener('click', function () {
            var rid = b.getAttribute('data-rekod');
            if (sel) { sel.value = rid && OPEN[rid] ? rid : ''; showBills(sel.value, b.getAttribute('data-bil')); }
            modal.show();
        });
    });
    // Dari halaman Tunggakan: pembayaran.php?rekod=<rental id> terus membuka borang bagi akaun tersebut
    var pre = new URLSearchParams(location.search).get('rekod');
    if (pre && sel && OPEN[pre]) { sel.value = pre; showBills(pre); modal.show(); }
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
