<?php
/**
 * Pengurusan Premis (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `premis`.
 *
 * Tindakan (POST + CSRF): create, update, delete. Eksport CSV melalui ?export=csv.
 * Peraturan:
 *  - Status "Disewa" (rented) ditentukan oleh sewaan Aktif yang meliputi tarikh hari ini
 *    (includes/premis_status.php) — tidak boleh dipilih manual, dan premis yang ada sewaan
 *    aktif semasa tidak boleh ditukar kepada status lain.
 *  - Premis yang mempunyai sebarang rekod sewaan tidak boleh dipadam (FK RESTRICT);
 *    tukar status kepada Tidak Aktif sebagai ganti.
 */
$PAGE = 'premis'; $TITLE = 'Pengurusan Premis';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'premis');
require_once __DIR__ . '/includes/premis_status.php';
// Penyelarasan berkala status premis (hanya jika tetapan premis_sync_auto aktif)
if ($_SERVER['REQUEST_METHOD'] === 'GET') premis_sync_all();

const PREMIS_CATEGORIES = ['kedai' => 'Kedai', 'gerai' => 'Gerai', 'restoran' => 'Restoran', 'kiosk' => 'Kiosk'];
const PREMIS_STATUS = ['vacant' => 'Kosong', 'rented' => 'Disewa', 'maintenance' => 'Penyelenggaraan', 'inactive' => 'Tidak Aktif'];
const PREMIS_EDITABLE_STATUS = ['vacant', 'maintenance', 'inactive'];   // 'rented' diurus oleh modul Sewaan
const PREMIS_PER_PAGE = 10;

/** Penapis daripada GET (carian, kategori, lokasi, status). */
function premis_filters()
{
    $f = [
        'q' => trim((string)($_GET['q'] ?? '')),
        'kategori' => (string)($_GET['kategori'] ?? ''),
        'lokasi' => (int)($_GET['lokasi'] ?? 0),
        'status' => (string)($_GET['status'] ?? ''),
    ];
    if (!isset(PREMIS_CATEGORIES[$f['kategori']])) $f['kategori'] = '';
    if (!isset(PREMIS_STATUS[$f['status']])) $f['status'] = '';
    return $f;
}
/** Klausa WHERE + parameter bagi penapis. */
function premis_where(array $f)
{
    $w = []; $p = [];
    if ($f['q'] !== '') {
        $w[] = '(p.code LIKE ? OR p.lot_no LIKE ? OR l.name LIKE ? OR p.size_desc LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        array_push($p, $like, $like, $like, $like);
    }
    if ($f['kategori'] !== '') { $w[] = 'p.category = ?'; $p[] = $f['kategori']; }
    if ($f['lokasi'])          { $w[] = 'p.location_id = ?'; $p[] = $f['lokasi']; }
    if ($f['status'] !== '')   { $w[] = 'p.status = ?'; $p[] = $f['status']; }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p];
}
/** Kod premis seterusnya yang dicadangkan (PR-0001, PR-0002, ...). */
function premis_next_code()
{
    $n = (int)db_value("SELECT MAX(CAST(SUBSTRING(code, 4) AS UNSIGNED)) FROM premises WHERE code REGEXP '^PR-[0-9]+$'");
    return 'PR-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}

$filters = premis_filters();

/* ---------- Eksport CSV (mengikut penapis semasa) ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    [$where, $params] = premis_where($filters);
    $rows = db_run("SELECT p.code, p.lot_no, p.category, l.name AS location, p.size_desc, p.monthly_rent, p.status, p.notes
                      FROM premises p JOIN locations l ON l.id = p.location_id $where ORDER BY p.code", $params)->fetchAll();
    audit_log('premises.export', 'premises', null, null, ['rows' => count($rows), 'filters' => $filters]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="premis_' . (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // BOM supaya Excel membaca UTF-8 dengan betul
    fputcsv($out, ['Kod', 'No. Lot', 'Kategori', 'Lokasi', 'Keluasan', 'Sewa Bulanan (RM)', 'Status', 'Catatan']);
    foreach ($rows as $r) {
        // Elak suntikan formula dalam Excel (=, +, -, @)
        $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v;
        fputcsv($out, array_map($safe, [$r['code'], $r['lot_no'], PREMIS_CATEGORIES[$r['category']] ?? $r['category'], $r['location'],
                                        $r['size_desc'], number_format((float)$r['monthly_rent'], 2, '.', ''), PREMIS_STATUS[$r['status']] ?? $r['status'], $r['notes']]));
    }
    exit;
}

/* ---------- Tambah / Kemaskini / Padam ---------- */
$errors = [];
$old = null;          // input borang (dipaparkan semula jika ada ralat)
$openModal = null;    // 'create' | 'update'
$back = 'premis.php' . (($qs = http_build_query(array_filter($filters))) ? "?$qs" : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $cur = $id ? db_row('SELECT p.*, (SELECT COUNT(*) FROM rentals r WHERE r.premise_id = p.id) AS n_rentals,
                                (SELECT COUNT(*) FROM rentals r WHERE ' . PREMIS_SQL_ACTIVE_NOW . ') AS n_active
                           FROM premises p WHERE p.id = ?', [$id]) : null;

    if ($action === 'delete') {
        if (!$cur) {
            set_flash('Premis tidak dijumpai.', false);
        } elseif ($cur['n_rentals'] > 0) {
            set_flash('Premis ' . $cur['code'] . ' mempunyai rekod sewaan dan tidak boleh dipadam. Tukar status kepada Tidak Aktif sebagai ganti.', false);
        } else {
            try {
                db_run('DELETE FROM premises WHERE id = ?', [$id]);
                audit_log('premises.delete', 'premises', $id, $cur, null);
                set_flash('Premis ' . $cur['code'] . ' telah dipadam.');
            } catch (PDOException $e) {   // dilindungi juga oleh FK RESTRICT
                set_flash('Premis ' . $cur['code'] . ' tidak dapat dipadam kerana mempunyai rekod berkaitan.', false);
            }
        }
        header("Location: $back"); exit;
    }

    if ($action === 'create' || $action === 'update') {
        $old = [
            'id' => $id,
            'code' => strtoupper(trim((string)($_POST['code'] ?? ''))),
            'lot_no' => trim((string)($_POST['lot_no'] ?? '')),
            'category' => (string)($_POST['category'] ?? ''),
            'location_id' => (int)($_POST['location_id'] ?? 0),
            'size_desc' => trim((string)($_POST['size_desc'] ?? '')),
            'monthly_rent' => trim((string)($_POST['monthly_rent'] ?? '')),
            'status' => (string)($_POST['status'] ?? 'vacant'),
            'notes' => trim((string)($_POST['notes'] ?? '')),
        ];
        $openModal = $action;
        if ($action === 'update' && !$cur) $errors['code'] = 'Premis tidak dijumpai.';

        if (!preg_match('/^PR-\d{4,6}$/', $old['code'])) $errors['code'] = 'Kod premis mesti dalam format PR-0000.';
        elseif (db_value('SELECT id FROM premises WHERE code = ? AND id <> ?', [$old['code'], $id])) $errors['code'] = 'Kod premis ini telah digunakan.';

        if ($old['lot_no'] === '') $errors['lot_no'] = 'Sila masukkan No. Lot.';
        elseif (mb_strlen($old['lot_no']) > 30) $errors['lot_no'] = 'No. Lot terlalu panjang (maksimum 30 aksara).';
        if (!isset(PREMIS_CATEGORIES[$old['category']])) $errors['category'] = 'Sila pilih kategori.';

        $loc = $old['location_id'] ? db_row('SELECT id, status FROM locations WHERE id = ?', [$old['location_id']]) : null;
        $keepLoc = $cur && (int)$cur['location_id'] === $old['location_id'];   // lokasi asal dibenarkan walaupun kini tidak aktif
        if (!$loc || ($loc['status'] !== 'active' && !$keepLoc)) $errors['location_id'] = 'Sila pilih lokasi yang aktif.';
        elseif (!isset($errors['lot_no']) && db_value('SELECT id FROM premises WHERE location_id = ? AND lot_no = ? AND id <> ?', [$old['location_id'], $old['lot_no'], $id]))
            $errors['lot_no'] = 'No. Lot ini sudah wujud di lokasi yang dipilih.';

        if (mb_strlen($old['size_desc']) > 50) $errors['size_desc'] = 'Keluasan terlalu panjang (maksimum 50 aksara).';
        if (!is_numeric($old['monthly_rent']) || (float)$old['monthly_rent'] <= 0 || (float)$old['monthly_rent'] > 99999999.99
            || !preg_match('/^\d+(\.\d{1,2})?$/', $old['monthly_rent'])) $errors['monthly_rent'] = 'Sila masukkan kadar sewa yang sah (cth: 450.00).';
        if (mb_strlen($old['notes']) > 255) $errors['notes'] = 'Catatan terlalu panjang (maksimum 255 aksara).';

        // Status: 'rented' hanya melalui sewaan aktif
        if ($cur && $cur['n_active'] > 0) $old['status'] = 'rented';
        elseif (!in_array($old['status'], PREMIS_EDITABLE_STATUS, true)) $errors['status'] = 'Sila pilih status yang sah. Status Disewa ditetapkan melalui modul Sewaan.';

        if (!$errors) {
            $vals = [$old['code'], $old['location_id'], $old['lot_no'], $old['category'], $old['size_desc'] ?: null,
                     number_format((float)$old['monthly_rent'], 2, '.', ''), $old['status'], $old['notes'] ?: null];
            try {
                if ($action === 'create') {
                    db_run('INSERT INTO premises (code, location_id, lot_no, category, size_desc, monthly_rent, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $vals);
                    $newId = (int)db()->lastInsertId();
                    audit_log('premises.create', 'premises', $newId, null, array_combine(['code', 'location_id', 'lot_no', 'category', 'size_desc', 'monthly_rent', 'status', 'notes'], $vals));
                    set_flash('Premis ' . $old['code'] . ' telah berjaya didaftarkan.');
                } else {
                    db_run('UPDATE premises SET code = ?, location_id = ?, lot_no = ?, category = ?, size_desc = ?, monthly_rent = ?, status = ?, notes = ? WHERE id = ?', array_merge($vals, [$id]));
                    $before = array_intersect_key($cur, array_flip(['code', 'location_id', 'lot_no', 'category', 'size_desc', 'monthly_rent', 'status', 'notes']));
                    audit_log('premises.update', 'premises', $id, $before, array_combine(array_keys($before), $vals));
                    set_flash('Maklumat premis ' . $old['code'] . ' telah dikemaskini.');
                }
                header("Location: $back"); exit;
            } catch (PDOException $e) {
                error_log('[eSewaan MBAS] Simpan premis gagal: ' . $e->getMessage());
                $errors['code'] = 'Maklumat premis tidak dapat disimpan. Sila semak semula dan cuba lagi.';
            }
        }
    }
}

/* ---------- Data paparan ---------- */
require __DIR__ . '/includes/header.php';

$locations = db_run('SELECT id, name, status FROM locations ORDER BY name')->fetchAll();
$counts = db_run('SELECT status, COUNT(*) n FROM premises GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$totalAll = array_sum($counts);

[$where, $params] = premis_where($filters);
$total = (int)db_value("SELECT COUNT(*) FROM premises p JOIN locations l ON l.id = p.location_id $where", $params);
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / PREMIS_PER_PAGE)));
$offset = ($page - 1) * PREMIS_PER_PAGE;
$rows = db_run("SELECT p.*, l.name AS location_name, l.address AS location_address,
                       (SELECT COUNT(*) FROM rentals r WHERE r.premise_id = p.id) AS n_rentals,
                       (SELECT COUNT(*) FROM rentals r WHERE " . PREMIS_SQL_ACTIVE_NOW . ") AS n_active
                  FROM premises p JOIN locations l ON l.id = p.location_id
                  $where ORDER BY p.code LIMIT " . PREMIS_PER_PAGE . " OFFSET $offset", $params)->fetchAll();

// Sewaan aktif / terkini bagi premis di halaman ini (untuk paparan butiran)
$rentalsBy = [];
if ($rows) {
    $ids = array_column($rows, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_run("SELECT r.premise_id, r.account_no, r.business_name, r.start_date, r.end_date, r.status, o.full_name
                       FROM rentals r JOIN owners o ON o.id = r.owner_id
                      WHERE r.premise_id IN ($in) ORDER BY r.start_date DESC", $ids) as $r) {
        $rentalsBy[$r['premise_id']][] = $r;
    }
}
$RENTAL_STATUS = ['active' => 'Aktif', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan', 'pending' => 'Menunggu'];

function p_err($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback d-block" data-server-error>' . e($errors[$k]) . '</div>' : ''; }
/** Mesej lalai (validasi pelayar) disembunyikan jika pelayan sudah memberi ralat untuk medan ini — elak dua mesej serentak. */
function p_fb($errors, $k, $default) { return '<div class="invalid-feedback' . (isset($errors[$k]) ? ' d-none' : '') . '">' . e($default) . '</div>' . p_err($errors, $k); }
function p_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
$form = $old ?? ['id' => 0, 'code' => premis_next_code(), 'lot_no' => '', 'category' => '', 'location_id' => 0, 'size_desc' => '', 'monthly_rent' => '', 'status' => 'vacant', 'notes' => ''];
?>

<?php page_header('Pengurusan Premis', 'Senarai semua premis milik MBAS yang boleh disewa.',
    '<a class="btn btn-outline-mbas" href="?' . e(http_build_query(array_filter($filters) + ['export' => 'csv'])) . '"><i class="bi bi-file-earmark-excel"></i> Eksport</a>'
  . '<button class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalPremis" data-premis-new><i class="bi bi-plus-lg"></i> Tambah Premis</button>'); ?>

<?= flash() ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Premis', number_format($totalAll), 'bi-shop') ?>
    <?= stat_card('Disewa', number_format($counts['rented'] ?? 0), 'bi-house-check') ?>
    <?= stat_card('Kosong', number_format($counts['vacant'] ?? 0), 'bi-house-dash') ?>
    <?= stat_card('Penyelenggaraan', number_format($counts['maintenance'] ?? 0), 'bi-tools', '', 'yellow') ?>
</div>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="premis.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari kod, nombor lot atau lokasi..."></div>
        <select class="form-select" name="kategori" aria-label="Kategori">
            <option value="">Semua Kategori</option>
            <?php foreach (PREMIS_CATEGORIES as $k => $v): ?><option value="<?= $k ?>"<?= $filters['kategori'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" name="lokasi" aria-label="Lokasi">
            <option value="">Semua Lokasi</option>
            <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $filters['lokasi'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" name="status" aria-label="Status">
            <option value="">Semua Status</option>
            <?php foreach (PREMIS_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if (array_filter($filters)): ?><a href="premis.php" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Kod</th><th>No. Lot</th><th>Kategori</th><th>Lokasi</th><th>Keluasan</th><th class="text-end">Sewa / Bulan</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="8"><i class="bi bi-search me-1"></i> Tiada rekod sepadan dengan carian atau penapis.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $rents = $rentalsBy[$r['id']] ?? [];
                $data = [
                    'id' => (int)$r['id'], 'code' => $r['code'], 'lot_no' => $r['lot_no'], 'category' => $r['category'],
                    'category_label' => t(PREMIS_CATEGORIES[$r['category']] ?? $r['category']),
                    'location_id' => (int)$r['location_id'], 'location' => $r['location_name'], 'address' => $r['location_address'],
                    'size_desc' => $r['size_desc'], 'monthly_rent' => $r['monthly_rent'], 'rent_label' => rm($r['monthly_rent']),
                    'status' => $r['status'], 'status_label' => t(PREMIS_STATUS[$r['status']] ?? $r['status']),
                    'notes' => $r['notes'], 'n_rentals' => (int)$r['n_rentals'], 'n_active' => (int)$r['n_active'],
                    'updated' => date('d/m/Y H:i', strtotime($r['updated_at'])),
                    'rentals' => array_map(fn($x) => [
                        'account' => $x['account_no'], 'business' => $x['business_name'], 'owner' => $x['full_name'],
                        'period' => date('d/m/Y', strtotime($x['start_date'])) . ' – ' . date('d/m/Y', strtotime($x['end_date'])),
                        'status' => t($RENTAL_STATUS[$x['status']] ?? $x['status']),
                    ], array_slice($rents, 0, 5)),
                ]; ?>
                <tr>
                    <td class="mono"><?= e($r['code']) ?></td>
                    <td class="cell-main"><?= e($r['lot_no']) ?></td>
                    <td><?= e(PREMIS_CATEGORIES[$r['category']] ?? $r['category']) ?></td>
                    <td><i class="bi bi-geo-alt text-mbas me-1"></i><?= e($r['location_name']) ?></td>
                    <td class="text-muted"><?= e($r['size_desc'] ?? '—') ?></td>
                    <td class="text-end fw-bold"><?= rm($r['monthly_rent']) ?></td>
                    <td><?= status_badge(PREMIS_STATUS[$r['status']] ?? $r['status']) ?></td>
                    <td>
                        <div class="row-actions" data-premis="<?= e(json_encode($data, JSON_UNESCAPED_UNICODE)) ?>">
                            <button type="button" class="btn-icon" title="Lihat" data-premis-view><i class="bi bi-eye"></i></button>
                            <button type="button" class="btn-icon" title="Kemaskini" data-premis-edit><i class="bi bi-pencil"></i></button>
                            <form method="post" action="<?= e($back) ?>" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="button" class="btn-icon danger" title="Padam" data-premis-delete><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, PREMIS_PER_PAGE) ?>
</div>

<!-- Modal tambah / kemaskini premis -->
<div class="modal fade" id="modalPremis" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="<?= e($back) ?>" novalidate id="premisForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $form['id'] ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title" data-title-new="Tambah Premis Baharu" data-title-edit="Kemaskini Premis"><?= $form['id'] ? 'Kemaskini Premis' : 'Tambah Premis Baharu' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="f_code">Kod Premis <span class="req">*</span></label><input class="form-control mono<?= p_inv($errors, 'code') ?>" id="f_code" name="code" value="<?= e($form['code']) ?>" required pattern="PR-[0-9]{4,6}" maxlength="10" data-next="<?= e(premis_next_code()) ?>"><?= p_fb($errors, 'code', 'Kod premis mesti dalam format PR-0000.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="f_lot">No. Lot <span class="req">*</span></label><input class="form-control<?= p_inv($errors, 'lot_no') ?>" id="f_lot" name="lot_no" value="<?= e($form['lot_no']) ?>" placeholder="cth: Lot G-14" required maxlength="30"><?= p_fb($errors, 'lot_no', 'Sila masukkan No. Lot.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="f_cat">Kategori <span class="req">*</span></label><select class="form-select<?= p_inv($errors, 'category') ?>" id="f_cat" name="category" required><option value="">— Pilih kategori —</option><?php foreach (PREMIS_CATEGORIES as $k => $v): ?><option value="<?= $k ?>"<?= $form['category'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><?= p_fb($errors, 'category', 'Sila pilih kategori.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="f_loc">Lokasi <span class="req">*</span></label><select class="form-select<?= p_inv($errors, 'location_id') ?>" id="f_loc" name="location_id" required><option value="">— Pilih lokasi —</option><?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (int)$form['location_id'] === (int)$l['id'] ? ' selected' : '' ?><?= $l['status'] !== 'active' ? ' data-inactive="1"' : '' ?>><?= e($l['name']) ?><?= $l['status'] !== 'active' ? ' (Tidak Aktif)' : '' ?></option><?php endforeach; ?></select><?= p_fb($errors, 'location_id', 'Sila pilih lokasi.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="f_size">Keluasan</label><input class="form-control<?= p_inv($errors, 'size_desc') ?>" id="f_size" name="size_desc" value="<?= e($form['size_desc']) ?>" placeholder="cth: 12 x 15 kaki" maxlength="50"><?= p_err($errors, 'size_desc') ?></div>
                    <div class="col-md-6"><label class="form-label" for="f_rent">Kadar Sewa Bulanan (RM) <span class="req">*</span></label><input type="number" class="form-control<?= p_inv($errors, 'monthly_rent') ?>" id="f_rent" name="monthly_rent" value="<?= e($form['monthly_rent']) ?>" placeholder="0.00" min="0.01" max="99999999.99" step="0.01" required><?= p_fb($errors, 'monthly_rent', 'Sila masukkan kadar sewa yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="f_status">Status</label>
                        <select class="form-select<?= p_inv($errors, 'status') ?>" id="f_status" name="status">
                            <?php foreach (PREMIS_EDITABLE_STATUS as $k): ?><option value="<?= $k ?>"<?= $form['status'] === $k ? ' selected' : '' ?>><?= e(PREMIS_STATUS[$k]) ?></option><?php endforeach; ?>
                            <option value="rented" disabled<?= $form['status'] === 'rented' ? ' selected' : '' ?>>Disewa</option>
                        </select>
                        <div class="form-text" id="f_status_note">Status Disewa ditetapkan secara automatik melalui modul Sewaan.</div><?= p_err($errors, 'status') ?></div>
                    <div class="col-12"><label class="form-label" for="f_notes">Catatan</label><textarea class="form-control<?= p_inv($errors, 'notes') ?>" id="f_notes" name="notes" rows="3" maxlength="255"><?= e($form['notes']) ?></textarea><?= p_err($errors, 'notes') ?></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal" data-cancel>Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal butiran premis -->
<div class="modal fade" id="modalPremisView" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Butiran Premis <span class="mono text-mbas ms-1" data-v="code"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="info-grid mb-4">
                    <div><dt>No. Lot</dt><dd data-v="lot_no"></dd></div>
                    <div><dt>Kategori</dt><dd data-v="category_label"></dd></div>
                    <div><dt>Lokasi</dt><dd data-v="location"></dd></div>
                    <div><dt>Alamat Lokasi</dt><dd data-v="address"></dd></div>
                    <div><dt>Keluasan</dt><dd data-v="size_desc"></dd></div>
                    <div><dt>Sewa Bulanan</dt><dd class="fw-bold" data-v="rent_label"></dd></div>
                    <div><dt>Status</dt><dd data-v="status_label"></dd></div>
                    <div><dt>Dikemaskini</dt><dd data-v="updated"></dd></div>
                    <div style="grid-column:1/-1"><dt>Catatan</dt><dd data-v="notes"></dd></div>
                </dl>
                <h6 class="fw-bold mb-2">Rekod Sewaan <span class="text-muted small fw-normal">(<span data-v="n_rentals"></span>)</span></h6>
                <div class="table-responsive">
                    <table class="table table-mbas mb-0">
                        <thead><tr><th>No. Akaun</th><th>Perniagaan</th><th>Pemilik</th><th>Tempoh</th><th>Status</th></tr></thead>
                        <tbody id="viewRentals"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-mbas" id="viewEdit"><i class="bi bi-pencil"></i> Kemaskini</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('premisForm'), modalEl = document.getElementById('modalPremis');
    // Apabila medan yang ditolak oleh pelayan diubah: buang mesej pelayan, kembalikan validasi biasa (satu mesej sahaja)
    function clearServerError(ev) {
        var box = ev.target.closest('[class*=col-]'), s = box && box.querySelector('[data-server-error]');
        if (!s) return;
        s.remove(); ev.target.classList.remove('is-invalid');
        var d = box.querySelector('.invalid-feedback.d-none'); if (d) d.classList.remove('d-none');
    }
    form.addEventListener('input', clearServerError); form.addEventListener('change', clearServerError);
    var viewEl = document.getElementById('modalPremisView'), current = null;
    var EMPTY = '—';
    function data(btn) { return JSON.parse(btn.closest('[data-premis]').getAttribute('data-premis')); }
    // Status dikunci "Disewa" hanya jika ada sewaan Aktif yang meliputi hari ini (n_active).
    // Premis bertanda Disewa tanpa sewaan aktif semasa → dicadangkan Kosong dan boleh disunting.
    function setStatus(st, locked, stale) {
        var sel = form.elements.status, rented = sel.querySelector('option[value=rented]');
        rented.disabled = !locked; sel.value = st; sel.disabled = locked;
        document.getElementById('f_status_note').textContent = locked
            ? 'Premis ini mempunyai sewaan aktif. Status dikemaskini melalui modul Sewaan.'
            : stale ? 'Tiada sewaan aktif bagi tempoh semasa. Status akan disimpan sebagai Kosong.'
            : 'Status Disewa ditetapkan secara automatik melalui modul Sewaan.';
    }
    function fill(p) {
        form.reset(); form.classList.remove('was-validated');
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('[data-server-error]').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.invalid-feedback.d-none').forEach(function (el) { el.classList.remove('d-none'); });
        var title = form.querySelector('.modal-title');
        form.elements.action.value = p ? 'update' : 'create';
        form.elements.id.value = p ? p.id : 0;
        title.textContent = title.getAttribute(p ? 'data-title-edit' : 'data-title-new');
        form.elements.code.value = p ? p.code : form.elements.code.getAttribute('data-next');
        form.elements.lot_no.value = p ? p.lot_no : String();
        form.elements.category.value = p ? p.category : String();
        form.elements.location_id.value = p ? p.location_id : String();
        form.elements.size_desc.value = p ? (p.size_desc || String()) : String();
        form.elements.monthly_rent.value = p ? p.monthly_rent : String();
        form.elements.notes.value = p ? (p.notes || String()) : String();
        var locked = !!p && p.n_active > 0, stale = !!p && !locked && p.status === 'rented';
        setStatus(locked ? 'rented' : (stale ? 'vacant' : (p ? p.status : 'vacant')), locked, stale);
        // Lokasi tidak aktif hanya boleh dikekalkan bagi premis sedia ada di lokasi itu
        form.querySelectorAll('#f_loc option[data-inactive]').forEach(function (o) { o.disabled = !(p && String(p.location_id) === o.value); });
    }
    // Pastikan select status dihantar walaupun dikunci (premis disewa)
    form.addEventListener('submit', function () { form.elements.status.disabled = false; });

    document.querySelectorAll('[data-premis-new]').forEach(function (b) { b.addEventListener('click', function () { fill(null); }); });
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-premis-edit], [data-premis-view], [data-premis-delete]');
        if (!b) return;
        var p = data(b);
        if (b.hasAttribute('data-premis-edit')) { fill(p); bootstrap.Modal.getOrCreateInstance(modalEl).show(); }
        if (b.hasAttribute('data-premis-view')) {
            current = p;
            viewEl.querySelectorAll('[data-v]').forEach(function (el) { var v = p[el.getAttribute('data-v')]; el.textContent = (v === null || v === undefined || v === String()) ? EMPTY : v; });
            var tb = document.getElementById('viewRentals'); tb.innerHTML = String();
            if (!p.rentals.length) { var tr = tb.insertRow(); var td = tr.insertCell(); td.colSpan = 5; td.className = 'text-muted'; td.textContent = 'Tiada rekod sewaan.'; }
            p.rentals.forEach(function (r) { var tr = tb.insertRow(); [r.account, r.business, r.owner, r.period, r.status].forEach(function (v, i) { var td = tr.insertCell(); td.textContent = v || EMPTY; if (i === 0) td.className = 'mono'; }); });
            bootstrap.Modal.getOrCreateInstance(viewEl).show();
        }
        if (b.hasAttribute('data-premis-delete')) {
            var f = b.closest('form');
            if (p.n_rentals > 0) {
                mbasToast('Premis {code} mempunyai rekod sewaan dan tidak boleh dipadam. Tukar status kepada Tidak Aktif sebagai ganti.'.replace('{code}', p.code), false);
                return;
            }
            mbasConfirm({ title: 'Padam Premis', text: 'Padam premis {code} ({lot})? Tindakan ini tidak boleh dibatalkan.'.replace('{code}', p.code).replace('{lot}', p.lot_no) }, function () { f.submit(); });
        }
    });
    document.getElementById('viewEdit').addEventListener('click', function () {
        bootstrap.Modal.getOrCreateInstance(viewEl).hide();
        fill(current); bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
<?php if ($openModal && $errors): ?>
    // Ralat pengesahan pelayan: buka semula borang dengan input & mesej ralat
    form.querySelectorAll('#f_loc option[data-inactive]').forEach(function (o) { o.disabled = o.value !== '<?= (int)($cur['location_id'] ?? 0) ?>'; });
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
<?php endif; ?>
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
