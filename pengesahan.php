<?php
/**
 * Pengesahan Bayaran (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `pengesahan`.
 *
 * Senarai bukti pindahan bank yang dimuat naik oleh pemilik (payments.method = bank_transfer & ada fail bukti).
 * Tab (GET ?tab=): semakan (Menunggu / Dalam Semakan), lulus, tolak, semua — bersama carian (q).
 * Tindakan (POST + CSRF):
 *  - aksi=lulus : status Berjaya, bil dikemas kini (Dibayar / Separa), resit RS-TAHUN-NNNNN dijana.
 *  - aksi=tolak : status Ditolak dengan sebab (wajib).
 * Kelulusan disekat jika bil telah dijelaskan melalui bayaran lain (elak bayaran berganda).
 */
$PAGE = 'pengesahan'; $TITLE = 'Pengesahan Bayaran';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'pengesahan');
require_once __DIR__ . '/includes/kewangan.php';

const PG_TABS = [
    'semakan' => ['Dalam Semakan', "py.status IN ('pending', 'under_review')"],
    'lulus'   => ['Diluluskan', "py.status = 'successful'"],
    'tolak'   => ['Ditolak', "py.status = 'rejected'"],
    'semua'   => ['Semua', '1=1'],
];
const PG_PER_PAGE = 10;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';
    $catatan = trim((string)($_POST['catatan'] ?? ''));
    $back = 'pengesahan.php' . (($t = $_POST['tab'] ?? '') && isset(PG_TABS[$t]) && $t !== 'semakan' ? '?tab=' . $t : '');
    try {
        if ($aksi === 'lulus') {
            [$rid, $rno] = kew_approve($id);
            $ref = db_value('SELECT payment_ref FROM payments WHERE id = ?', [$id]);
            set_flash('Bayaran <strong>' . e($ref) . '</strong> telah diluluskan. Resit <a href="resit.php?id=' . $rid . '" class="fw-bold">' . e($rno) . '</a> telah dijana.');
        } elseif ($aksi === 'tolak') {
            if ($catatan === '') throw new DomainException('Sila nyatakan sebab penolakan dalam Catatan Admin.');
            if (mb_strlen($catatan) > 255) throw new DomainException('Catatan terlalu panjang (maksimum 255 aksara).');
            $p = kew_reject($id, $catatan);
            set_flash('Bukti bayaran <strong>' . e($p['payment_ref']) . '</strong> telah ditolak.');
        } else {
            throw new DomainException('Tindakan tidak sah.');
        }
    } catch (DomainException $e) {
        set_flash(e($e->getMessage()), false);
    }
    header('Location: ' . $back); exit;
}

$tab = isset(PG_TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'semakan';
$q = trim((string)($_GET['q'] ?? ''));
$base = "FROM payments py JOIN rentals r ON r.id = py.rental_id JOIN owners o ON o.id = r.owner_id
         JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
         WHERE py.method = 'bank_transfer' AND py.proof_file IS NOT NULL";
$w = ''; $prm = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $w = ' AND (py.payment_ref LIKE ? OR r.account_no LIKE ? OR r.business_name LIKE ? OR o.full_name LIKE ? OR py.bank_ref LIKE ? OR p.code LIKE ?)';
    $prm = array_fill(0, 6, $like);
}
$counts = db_row('SELECT ' . implode(', ', array_map(fn($k, $v) => "COALESCE(SUM({$v[1]}), 0) AS $k", array_keys(PG_TABS), PG_TABS)) . " $base $w", $prm);
$total = (int)$counts[$tab];
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / PG_PER_PAGE)));
$rows = db_run("SELECT py.*, r.account_no, r.business_name, o.full_name, p.code AS premise_code, p.lot_no, l.name AS location_name,
                       (SELECT name FROM users u WHERE u.id = py.verified_by) AS verifier,
                       (SELECT rc.id FROM receipts rc WHERE rc.payment_id = py.id AND rc.cancelled_at IS NULL) AS receipt_id,
                       (SELECT rc.receipt_no FROM receipts rc WHERE rc.payment_id = py.id AND rc.cancelled_at IS NULL) AS receipt_no
                $base $w AND " . PG_TABS[$tab][1] . '
                ORDER BY py.created_at DESC, py.id DESC LIMIT ' . PG_PER_PAGE . ' OFFSET ' . (($page - 1) * PG_PER_PAGE), $prm)->fetchAll();

// Bil yang diperuntukkan bagi setiap bayaran (dengan baki semasa)
$bills = [];
if ($rows) {
    $ids = array_column($rows, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_run("SELECT a.payment_id, a.amount AS alloc, b.bill_no, b.bill_month, b.amount + b.late_charge AS total, b.late_charge,
                            b.amount + b.late_charge - " . KEW_SQL_PAID . " AS balance
                       FROM payment_allocations a JOIN rental_bills b ON b.id = a.bill_id
                      WHERE a.payment_id IN ($in) ORDER BY b.bill_month", $ids) as $b) {
        $bills[$b['payment_id']][] = $b;
    }
}
$monthsShort = function ($list) {
    $m = array_map(fn($b) => KEW_BULAN[(int)date('n', strtotime($b['bill_month']))] . ' ' . date('Y', strtotime($b['bill_month'])), $list);
    return $m ? (count($m) > 2 ? $m[0] . ' – ' . end($m) : implode(', ', $m)) : '—';
};
$tabUrl = fn($k) => 'pengesahan.php' . (($qs = http_build_query(array_filter(['tab' => $k === 'semakan' ? null : $k, 'q' => $q]))) ? "?$qs" : '');

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Pengesahan Bayaran', 'Semak bukti pembayaran yang dimuat naik oleh pemilik premis.'); ?>

<?= flash() ?>

<div class="card-mbas">
    <div class="nav-tabs-mbas">
        <?php foreach (PG_TABS as $k => [$label]): ?>
            <a href="<?= e($tabUrl($k)) ?>"<?= $tab === $k ? ' class="active" aria-current="page"' : '' ?> data-tab="<?= $k ?>"><?= e($label) ?>
                <?php if ($k === 'semakan'): ?><span class="nav-pill" style="background:var(--mbas-yellow);color:#5c4500"><?= (int)$counts[$k] ?></span>
                <?php else: ?><span class="chip ms-1 py-0 px-2"><?= number_format((int)$counts[$k]) ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </div>
    <form class="filter-bar" method="get" action="pengesahan.php" data-server-filter>
        <?php if ($tab !== 'semakan'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" value="<?= e($q) ?>" placeholder="Cari no. rujukan, akaun atau premis..."></div>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if ($q !== ''): ?><a href="<?= e('pengesahan.php' . ($tab !== 'semakan' ? '?tab=' . $tab : '')) ?>" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Rujukan</th><th>Premis / Pemilik</th><th>Bil</th><th class="text-end">Amaun</th><th>Kaedah &amp; No. Rujukan Bank</th><th>Dihantar</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="8"><i class="bi bi-inbox me-1"></i> <?= $q !== '' ? 'Tiada rekod sepadan dengan carian.' : 'Tiada bukti bayaran dalam kategori ini.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $st = KEW_PAY_STATUS[$r['status']] === 'Berjaya' ? 'Diluluskan' : KEW_PAY_STATUS[$r['status']];
                if ($r['status'] === 'pending') $st = 'Dalam Semakan';
                $pb = $bills[$r['id']] ?? [];
                $file = $r['proof_file'] ? __DIR__ . '/' . $r['proof_file'] : '';
                $data = [
                    'id' => (int)$r['id'], 'ref' => $r['payment_ref'], 'biz' => $r['business_name'] ?: $r['premise_code'], 'owner' => $r['full_name'],
                    'akaun' => $r['account_no'], 'premis' => $r['premise_code'] . ' · ' . $r['lot_no'] . ', ' . $r['location_name'],
                    'bil' => array_map(fn($b) => ['no' => $b['bill_no'], 'bulan' => kew_month_label($b['bill_month']), 'jumlah' => rm($b['total']),
                                                   'caj' => (float)$b['late_charge'] > 0 ? rm($b['late_charge']) : '', 'baki' => rm(max(0, $b['balance'])), 'alloc' => rm($b['alloc'])], $pb),
                    'amaun' => rm($r['amount']), 'tarikh' => kew_date($r['paid_at']), 'kaedah' => t($r['channel'] ?: KEW_METHOD[$r['method']]),
                    'bank' => $r['bank_ref'] ?: '—', 'hantar' => kew_datetime($r['created_at']), 'status' => t($st),
                    'fail' => $file && is_file($file) ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : '', 'namaFail' => basename((string)$r['proof_file']),
                    'semak' => in_array($r['status'], ['pending', 'under_review'], true),
                    'oleh' => $r['verifier'] ? $r['verifier'] . ' · ' . kew_datetime($r['verified_at']) : '',
                    'sebab' => (string)$r['rejection_reason'], 'resit' => $r['receipt_id'] ? ['id' => (int)$r['receipt_id'], 'no' => $r['receipt_no']] : null,
                ];
            ?>
                <tr>
                    <td class="mono"><?= e($r['payment_ref']) ?></td>
                    <td><div class="cell-main"><?= e($r['business_name'] ?: $r['premise_code']) ?></div><div class="cell-sub"><?= e($r['full_name']) ?> · <?= e($r['account_no']) ?></div></td>
                    <td><?= e($monthsShort($pb)) ?></td>
                    <td class="text-end fw-bold"><?= rm($r['amount']) ?></td>
                    <td><div class="small fw-semibold"><?= e($r['channel'] ?: KEW_METHOD[$r['method']]) ?></div><div class="cell-sub mono"><?= e($r['bank_ref'] ?: '—') ?></div></td>
                    <td class="small text-muted"><?= kew_datetime($r['created_at']) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end">
                        <?php if ($data['semak']): ?>
                            <button class="btn btn-mbas btn-sm" data-semak="<?= e(json_encode($data)) ?>"><i class="bi bi-eye"></i> Semak</button>
                        <?php else: ?>
                            <button class="btn-icon" title="Lihat" data-semak="<?= e(json_encode($data)) ?>"><i class="bi bi-eye"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, PG_PER_PAGE) ?>
</div>

<!-- Modal semakan bukti -->
<div class="modal fade" id="modalSemak" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="pengesahan.php" id="formSemak" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="">
                <input type="hidden" name="aksi" value="">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <div class="modal-header" style="border-color:var(--mbas-border)">
                    <h5 class="modal-title fw-bold">Semakan Bukti Bayaran — <span data-f="ref"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-4">
                        <div class="col-md-5">
                            <div class="rounded-3 p-2 text-center" style="background:var(--mbas-bg);border:1px solid var(--mbas-border);min-height:260px;display:grid;place-items:center" data-preview></div>
                        </div>
                        <div class="col-md-7">
                            <dl class="info-grid mb-3">
                                <div><dt>Premis</dt><dd data-f="biz"></dd></div>
                                <div><dt>No. Akaun</dt><dd data-f="akaun"></dd></div>
                                <div><dt>Pemilik</dt><dd data-f="owner"></dd></div>
                                <div><dt>Lokasi</dt><dd data-f="premis"></dd></div>
                                <div><dt>Amaun Dibayar</dt><dd data-f="amaun"></dd></div>
                                <div><dt>Tarikh Bayar</dt><dd data-f="tarikh"></dd></div>
                                <div><dt>Kaedah</dt><dd data-f="kaedah"></dd></div>
                                <div><dt>Rujukan Bank</dt><dd class="mono" data-f="bank"></dd></div>
                            </dl>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm mb-0 small">
                                    <thead><tr><th>Bil</th><th class="text-end">Amaun Bil</th><th class="text-end">Dibayar</th><th class="text-end">Baki Semasa</th></tr></thead>
                                    <tbody data-bills></tbody>
                                </table>
                            </div>
                            <div data-done class="small mb-2"></div>
                            <div data-input>
                                <label class="form-label" for="catatan">Catatan Admin</label>
                                <textarea class="form-control" id="catatan" name="catatan" rows="2" maxlength="255" placeholder="Wajib diisi jika ditolak"></textarea>
                                <div class="invalid-feedback">Sila nyatakan sebab penolakan.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-color:var(--mbas-border)">
                    <span data-actions>
                        <button type="button" class="btn btn-outline-mbas" style="border-color:var(--mbas-red);color:var(--mbas-red)" data-act="tolak"><i class="bi bi-x-lg"></i> Tolak</button>
                        <button type="button" class="btn btn-mbas" data-act="lulus"><i class="bi bi-check-lg"></i> Luluskan &amp; Jana Resit</button>
                    </span>
                    <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal" data-close>Tutup</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('modalSemak'), form = document.getElementById('formSemak');
    var modal = bootstrap.Modal.getOrCreateInstance(el), cur = null;
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
    function fill(d) {
        cur = d;
        el.querySelectorAll('[data-f]').forEach(function (n) { n.textContent = d[n.getAttribute('data-f')] || '—'; });
        form.elements.id.value = d.id; form.elements.aksi.value = '';
        form.elements.catatan.value = ''; form.elements.catatan.classList.remove('is-invalid');
        var pv = el.querySelector('[data-preview]'), url = 'bukti.php?id=' + d.id;
        if (d.fail === 'pdf') pv.innerHTML = '<div><i class="bi bi-file-earmark-pdf text-mbas" style="font-size:3rem"></i><div class="small fw-semibold mt-2">' + esc(d.namaFail) + '</div><a class="btn btn-light-mbas btn-sm mt-2" target="_blank" rel="noopener" href="' + url + '"><i class="bi bi-box-arrow-up-right"></i> ' + mbasT('Buka fail') + '</a></div>';
        else if (d.fail) pv.innerHTML = '<a href="' + url + '" target="_blank" rel="noopener" title="' + mbasT('Buka saiz penuh') + '"><img src="' + url + '" alt="' + mbasT('Bukti bayaran') + '" style="max-width:100%;max-height:340px;border-radius:8px"></a>';
        else pv.innerHTML = '<div><i class="bi bi-file-earmark-x text-muted" style="font-size:3rem"></i><div class="small fw-semibold mt-2">' + esc(d.namaFail || '—') + '</div><div class="small text-danger">' + mbasT('Fail bukti tidak dijumpai pada pelayan.') + '</div></div>';
        el.querySelector('[data-bills]').innerHTML = (d.bil || []).map(function (b) {
            return '<tr><td><div class="fw-semibold">' + esc(b.bulan) + '</div><div class="text-muted mono">' + esc(b.no) + '</div></td><td class="text-end">' + esc(b.jumlah)
                + (b.caj ? '<div class="text-muted">' + mbasT('termasuk caj lewat') + ' ' + esc(b.caj) + '</div>' : '') + '</td><td class="text-end">' + esc(b.alloc) + '</td><td class="text-end">' + esc(b.baki) + '</td></tr>';
        }).join('') || '<tr><td colspan="4" class="text-muted">—</td></tr>';
        el.querySelector('[data-input]').style.display = d.semak ? '' : 'none';
        el.querySelector('[data-actions]').style.display = d.semak ? '' : 'none';
        var done = el.querySelector('[data-done]'), h = '';
        if (!d.semak) {
            h = '<div><span class="text-muted">' + mbasT('Status') + ':</span> <strong>' + esc(d.status) + '</strong>' + (d.oleh ? ' · ' + esc(d.oleh) : '') + '</div>';
            if (d.sebab) h += '<div><span class="text-muted">' + mbasT('Sebab') + ':</span> ' + esc(d.sebab) + '</div>';
            if (d.resit) h += '<div class="mt-1"><a class="btn btn-light-mbas btn-sm" href="resit.php?id=' + d.resit.id + '"><i class="bi bi-receipt"></i> ' + mbasT('Lihat Resit') + ' ' + esc(d.resit.no) + '</a></div>';
        }
        done.innerHTML = h;
    }
    document.querySelectorAll('[data-semak]').forEach(function (b) {
        b.addEventListener('click', function () { fill(JSON.parse(b.getAttribute('data-semak'))); modal.show(); });
    });
    el.querySelector('[data-act="tolak"]').addEventListener('click', function () {
        var c = form.elements.catatan;
        if (!c.value.trim()) { c.classList.add('is-invalid'); c.focus(); return; }
        c.classList.remove('is-invalid');
        form.elements.aksi.value = 'tolak'; form.submit();
    });
    el.querySelector('[data-act="lulus"]').addEventListener('click', function () {
        var d = cur; modal.hide();
        mbasConfirm({ title: mbasT('Luluskan Bayaran'), text: mbasT('Luluskan bayaran') + ' ' + d.ref + ' (' + d.amaun + ') ' + mbasT('dan jana resit? Status bil akan dikemas kini.'), yes: mbasT('Ya, Luluskan'), icon: 'bi-check-lg', btn: 'btn-mbas' }, function () {
            form.elements.aksi.value = 'lulus'; form.submit();
        });
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
