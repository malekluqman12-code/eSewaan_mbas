<?php
/**
 * Lokasi Premis (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `lokasi`.
 *
 * Tindakan (POST + CSRF): create, update, delete.
 * Peraturan:
 *  - Lokasi yang masih mempunyai premis tidak boleh dipadam (FK RESTRICT); tukar status kepada Tidak Aktif.
 *  - Lokasi Tidak Aktif tidak boleh dipilih untuk premis baharu (disemak dalam premis.php).
 */
$PAGE = 'lokasi'; $TITLE = 'Lokasi Premis';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'lokasi');

const LOKASI_STATUS = ['active' => 'Aktif', 'inactive' => 'Tidak Aktif'];
const LOKASI_ZONES = ['Zon Bandar', 'Zon Utara', 'Zon Selatan'];

function lokasi_filters()
{
    $f = [
        'q' => trim((string)($_GET['q'] ?? '')),
        'zon' => trim((string)($_GET['zon'] ?? '')),
        'status' => (string)($_GET['status'] ?? ''),
    ];
    if (!isset(LOKASI_STATUS[$f['status']])) $f['status'] = '';
    return $f;
}
/** Kod lokasi seterusnya yang dicadangkan (LK-01, LK-02, ...). */
function lokasi_next_code()
{
    $n = (int)db_value("SELECT MAX(CAST(SUBSTRING(code, 4) AS UNSIGNED)) FROM locations WHERE code REGEXP '^LK-[0-9]+$'");
    return 'LK-' . str_pad((string)($n + 1), 2, '0', STR_PAD_LEFT);
}
/** Ikon paparan berdasarkan jenis lokasi (paparan sahaja, tiada dalam database). */
function lokasi_icon($name)
{
    $n = mb_strtolower($name);
    if (str_contains($n, 'pasar tani')) return 'bi-tree';
    if (str_contains($n, 'pasar')) return 'bi-basket';
    if (str_contains($n, 'selera') || str_contains($n, 'restoran')) return 'bi-cup-hot';
    if (str_contains($n, 'dataran')) return 'bi-signpost-split';
    if (str_contains($n, 'kompleks') || str_contains($n, 'niaga')) return 'bi-shop-window';
    return 'bi-building';
}

$filters = lokasi_filters();
$back = 'lokasi.php' . (($qs = http_build_query(array_filter($filters))) ? "?$qs" : '');
$errors = [];
$old = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $cur = $id ? db_row('SELECT l.*, (SELECT COUNT(*) FROM premises p WHERE p.location_id = l.id) AS n_premises FROM locations l WHERE l.id = ?', [$id]) : null;

    if ($action === 'delete') {
        if (!$cur) {
            set_flash('Lokasi tidak dijumpai.', false);
        } elseif ($cur['n_premises'] > 0) {
            set_flash('Lokasi ' . $cur['name'] . ' masih mempunyai ' . $cur['n_premises'] . ' premis dan tidak boleh dipadam. Tukar status kepada Tidak Aktif sebagai ganti.', false);
        } else {
            try {
                db_run('DELETE FROM locations WHERE id = ?', [$id]);
                audit_log('locations.delete', 'locations', $id, $cur, null);
                set_flash('Lokasi ' . $cur['name'] . ' telah dipadam.');
            } catch (PDOException $e) {
                set_flash('Lokasi ' . $cur['name'] . ' tidak dapat dipadam kerana mempunyai rekod berkaitan.', false);
            }
        }
        header("Location: $back"); exit;
    }

    if ($action === 'create' || $action === 'update') {
        $old = [
            'id' => $id,
            'code' => strtoupper(trim((string)($_POST['code'] ?? ''))),
            'name' => trim((string)($_POST['name'] ?? '')),
            'address' => trim((string)($_POST['address'] ?? '')),
            'zone' => trim((string)($_POST['zone'] ?? '')),
            'status' => (string)($_POST['status'] ?? 'active'),
        ];
        if ($action === 'update' && !$cur) $errors['code'] = 'Lokasi tidak dijumpai.';
        if (!preg_match('/^LK-\d{2,4}$/', $old['code'])) $errors['code'] = 'Kod lokasi mesti dalam format LK-00.';
        elseif (db_value('SELECT id FROM locations WHERE code = ? AND id <> ?', [$old['code'], $id])) $errors['code'] = 'Kod lokasi ini telah digunakan.';
        if ($old['name'] === '') $errors['name'] = 'Sila masukkan nama lokasi.';
        elseif (mb_strlen($old['name']) > 150) $errors['name'] = 'Nama lokasi terlalu panjang (maksimum 150 aksara).';
        elseif (db_value('SELECT id FROM locations WHERE name = ? AND id <> ?', [$old['name'], $id])) $errors['name'] = 'Nama lokasi ini sudah wujud.';
        if (mb_strlen($old['address']) > 255) $errors['address'] = 'Alamat terlalu panjang (maksimum 255 aksara).';
        if (mb_strlen($old['zone']) > 50) $errors['zone'] = 'Zon terlalu panjang (maksimum 50 aksara).';
        if (!isset(LOKASI_STATUS[$old['status']])) $errors['status'] = 'Sila pilih status yang sah.';

        if (!$errors) {
            $vals = [$old['code'], $old['name'], $old['address'] ?: null, $old['zone'] ?: null, $old['status']];
            $keys = ['code', 'name', 'address', 'zone', 'status'];
            try {
                if ($action === 'create') {
                    db_run('INSERT INTO locations (code, name, address, zone, status) VALUES (?, ?, ?, ?, ?)', $vals);
                    $newId = (int)db()->lastInsertId();
                    audit_log('locations.create', 'locations', $newId, null, array_combine($keys, $vals));
                    set_flash('Lokasi ' . $old['name'] . ' telah berjaya ditambah.');
                } else {
                    db_run('UPDATE locations SET code = ?, name = ?, address = ?, zone = ?, status = ? WHERE id = ?', array_merge($vals, [$id]));
                    audit_log('locations.update', 'locations', $id, array_intersect_key($cur, array_flip($keys)), array_combine($keys, $vals));
                    set_flash('Maklumat lokasi ' . $old['name'] . ' telah dikemaskini.');
                }
                header("Location: $back"); exit;
            } catch (PDOException $e) {
                error_log('[eSewaan MBAS] Simpan lokasi gagal: ' . $e->getMessage());
                $errors['code'] = 'Maklumat lokasi tidak dapat disimpan. Sila semak semula dan cuba lagi.';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';

$w = []; $p = [];
if ($filters['q'] !== '') {
    $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
    $w[] = '(l.name LIKE ? OR l.address LIKE ? OR l.code LIKE ?)'; array_push($p, $like, $like, $like);
}
if ($filters['zon'] !== '')    { $w[] = 'l.zone = ?'; $p[] = $filters['zon']; }
if ($filters['status'] !== '') { $w[] = 'l.status = ?'; $p[] = $filters['status']; }
$lokasi = db_run('SELECT l.*, COUNT(p.id) AS total,
                         COALESCE(SUM(p.status = \'rented\'), 0) AS rented,
                         COALESCE(SUM(p.status = \'vacant\'), 0) AS vacant
                    FROM locations l LEFT JOIN premises p ON p.location_id = l.id
                  ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . '
                   GROUP BY l.id ORDER BY l.code', $p)->fetchAll();
$zones = array_values(array_unique(array_merge(LOKASI_ZONES, db_run('SELECT DISTINCT zone FROM locations WHERE zone IS NOT NULL AND zone <> \'\' ORDER BY zone')->fetchAll(PDO::FETCH_COLUMN))));

function l_err($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback d-block" data-server-error>' . e($errors[$k]) . '</div>' : ''; }
/** Mesej lalai (validasi pelayar) disembunyikan jika pelayan sudah memberi ralat untuk medan ini — elak dua mesej serentak. */
function l_fb($errors, $k, $default) { return '<div class="invalid-feedback' . (isset($errors[$k]) ? ' d-none' : '') . '">' . e($default) . '</div>' . l_err($errors, $k); }
function l_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
$form = $old ?? ['id' => 0, 'code' => lokasi_next_code(), 'name' => '', 'address' => '', 'zone' => '', 'status' => 'active'];
?>

<?php page_header('Lokasi Premis', 'Kawasan dan kompleks premis sewaan di bawah seliaan MBAS.',
    '<button class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalLokasi" data-lokasi-new><i class="bi bi-plus-lg"></i> Tambah Lokasi</button>'); ?>

<?= flash() ?>

<div class="card-mbas mb-4">
    <form class="filter-bar" method="get" action="lokasi.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari nama lokasi atau alamat..."></div>
        <select class="form-select" name="zon" aria-label="Zon">
            <option value="">Semua Zon</option>
            <?php foreach ($zones as $z): ?><option<?= $filters['zon'] === $z ? ' selected' : '' ?>><?= e($z) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" name="status" aria-label="Status">
            <option value="">Semua Status</option>
            <?php foreach (LOKASI_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if (array_filter($filters)): ?><a href="lokasi.php" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
</div>

<div class="row g-4">
    <?php if (!$lokasi): ?>
        <div class="col-12"><div class="card-mbas"><div class="card-body-mbas text-center text-muted"><i class="bi bi-search me-1"></i> Tiada lokasi sepadan dengan carian atau penapis.</div></div></div>
    <?php endif; ?>
    <?php foreach ($lokasi as $l):
        $total = (int)$l['total']; $rented = (int)$l['rented'];
        $pct = $total ? (int)round($rented / $total * 100) : 0;
        $data = ['id' => (int)$l['id'], 'code' => $l['code'], 'name' => $l['name'], 'address' => $l['address'],
                 'zone' => $l['zone'], 'status' => $l['status'], 'total' => $total]; ?>
        <div class="col-md-6 col-xl-4">
            <div class="card-mbas h-100">
                <div class="card-body-mbas">
                    <div class="d-flex gap-3 align-items-start mb-3">
                        <div class="stat-icon"><i class="bi <?= lokasi_icon($l['name']) ?>"></i></div>
                        <div class="flex-grow-1">
                            <h3 class="h6 fw-bold mb-1"><?= e($l['name']) ?></h3>
                            <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($l['address'] ?: '—') ?></div>
                            <div class="small text-muted mt-1"><span class="mono"><?= e($l['code']) ?></span><?= $l['zone'] ? ' · ' . e($l['zone']) : '' ?><?php if ($l['status'] !== 'active'): ?> · <?= status_badge('Tidak Aktif') ?><?php endif; ?></div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">Kadar penghunian</span>
                        <strong class="text-mbas"><?= $pct ?>%</strong>
                    </div>
                    <div class="progress mb-3"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                    <div class="row text-center g-0 pt-3" style="border-top:1px solid var(--mbas-border)">
                        <div class="col"><div class="fw-bold fs-5"><?= number_format($total) ?></div><div class="small text-muted">Jumlah</div></div>
                        <div class="col"><div class="fw-bold fs-5"><?= number_format($rented) ?></div><div class="small text-muted">Disewa</div></div>
                        <div class="col"><div class="fw-bold fs-5"><?= number_format((int)$l['vacant']) ?></div><div class="small text-muted">Kosong</div></div>
                    </div>
                </div>
                <div class="d-flex gap-2 px-4 pb-4" data-lokasi="<?= e(json_encode($data, JSON_UNESCAPED_UNICODE)) ?>">
                    <a href="premis.php?lokasi=<?= (int)$l['id'] ?>" class="btn btn-light-mbas btn-sm flex-fill">Lihat Premis</a>
                    <button type="button" class="btn-icon" title="Kemaskini" data-lokasi-edit><i class="bi bi-pencil"></i></button>
                    <form method="post" action="<?= e($back) ?>" class="d-inline">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                        <button type="button" class="btn-icon danger" title="Padam" data-lokasi-delete><i class="bi bi-trash"></i></button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Modal tambah / kemaskini lokasi -->
<div class="modal fade" id="modalLokasi" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="<?= e($back) ?>" novalidate id="lokasiForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $form['id'] ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title" data-title-new="Tambah Lokasi Baharu" data-title-edit="Kemaskini Lokasi"><?= $form['id'] ? 'Kemaskini Lokasi' : 'Tambah Lokasi Baharu' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-5"><label class="form-label" for="l_code">Kod Lokasi <span class="req">*</span></label><input class="form-control mono<?= l_inv($errors, 'code') ?>" id="l_code" name="code" value="<?= e($form['code']) ?>" required pattern="LK-[0-9]{2,4}" maxlength="7" data-next="<?= e(lokasi_next_code()) ?>"><?= l_fb($errors, 'code', 'Kod lokasi mesti dalam format LK-00.') ?></div>
                    <div class="col-md-7"><label class="form-label" for="l_status">Status</label><select class="form-select<?= l_inv($errors, 'status') ?>" id="l_status" name="status"><?php foreach (LOKASI_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $form['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><?= l_err($errors, 'status') ?></div>
                    <div class="col-12"><label class="form-label" for="l_name">Nama Lokasi <span class="req">*</span></label><input class="form-control<?= l_inv($errors, 'name') ?>" id="l_name" name="name" value="<?= e($form['name']) ?>" placeholder="cth: Pasar Besar Alor Setar" required maxlength="150"><?= l_fb($errors, 'name', 'Sila masukkan nama lokasi.') ?></div>
                    <div class="col-12"><label class="form-label" for="l_address">Alamat</label><input class="form-control<?= l_inv($errors, 'address') ?>" id="l_address" name="address" value="<?= e($form['address']) ?>" placeholder="cth: Jalan Pasar, 05000 Alor Setar" maxlength="255"><?= l_err($errors, 'address') ?></div>
                    <div class="col-12"><label class="form-label" for="l_zone">Zon</label><input class="form-control<?= l_inv($errors, 'zone') ?>" id="l_zone" name="zone" value="<?= e($form['zone']) ?>" list="zoneList" maxlength="50" placeholder="cth: Zon Bandar"><datalist id="zoneList"><?php foreach ($zones as $z): ?><option value="<?= e($z) ?>"><?php endforeach; ?></datalist><?= l_err($errors, 'zone') ?></div>
                    <div class="col-12"><div class="form-text">Lokasi Tidak Aktif tidak boleh dipilih untuk premis baharu. Premis sedia ada tidak terjejas.</div></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal" data-cancel>Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('lokasiForm'), modalEl = document.getElementById('modalLokasi');
    // Apabila medan yang ditolak oleh pelayan diubah: buang mesej pelayan, kembalikan validasi biasa (satu mesej sahaja)
    function clearServerError(ev) {
        var box = ev.target.closest('[class*=col-]'), s = box && box.querySelector('[data-server-error]');
        if (!s) return;
        s.remove(); ev.target.classList.remove('is-invalid');
        var d = box.querySelector('.invalid-feedback.d-none'); if (d) d.classList.remove('d-none');
    }
    form.addEventListener('input', clearServerError); form.addEventListener('change', clearServerError);
    function fill(l) {
        form.reset(); form.classList.remove('was-validated');
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('[data-server-error]').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.invalid-feedback.d-none').forEach(function (el) { el.classList.remove('d-none'); });
        var title = form.querySelector('.modal-title');
        title.textContent = title.getAttribute(l ? 'data-title-edit' : 'data-title-new');
        form.elements.action.value = l ? 'update' : 'create';
        form.elements.id.value = l ? l.id : 0;
        form.elements.code.value = l ? l.code : form.elements.code.getAttribute('data-next');
        form.elements.name.value = l ? l.name : String();
        form.elements.address.value = l ? (l.address || String()) : String();
        form.elements.zone.value = l ? (l.zone || String()) : String();
        form.elements.status.value = l ? l.status : 'active';
    }
    document.querySelectorAll('[data-lokasi-new]').forEach(function (b) { b.addEventListener('click', function () { fill(null); }); });
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-lokasi-edit], [data-lokasi-delete]');
        if (!b) return;
        var l = JSON.parse(b.closest('[data-lokasi]').getAttribute('data-lokasi'));
        if (b.hasAttribute('data-lokasi-edit')) { fill(l); bootstrap.Modal.getOrCreateInstance(modalEl).show(); return; }
        if (l.total > 0) {
            mbasToast('Lokasi {name} masih mempunyai {n} premis dan tidak boleh dipadam. Tukar status kepada Tidak Aktif sebagai ganti.'.replace('{name}', l.name).replace('{n}', l.total), false);
            return;
        }
        var f = b.closest('form');
        mbasConfirm({ title: 'Padam Lokasi', text: 'Padam lokasi {name}? Tindakan ini tidak boleh dibatalkan.'.replace('{name}', l.name) }, function () { f.submit(); });
    });
<?php if ($old && $errors): ?>
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
<?php endif; ?>
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
