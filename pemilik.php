<?php
/**
 * Pengurusan Pemilik (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `pemilik`.
 *
 * Tindakan (POST + CSRF):
 *  - approve / reject : kelulusan permohonan akaun portal (pendaftaran sendiri + OTP)
 *  - create / update / delete : rekod pemilik (jadual owners)
 * Eksport CSV melalui ?export=csv (mengikut carian & penapis semasa).
 *
 * Status pemilik DIKIRA (tiada lajur status):
 *  - Tunggakan   : ada bil belum/separa bayar yang telah melepasi tarikh akhir
 *  - Aktif       : ada sewaan Aktif yang meliputi tarikh hari ini
 *  - Tidak Aktif : selain di atas
 * Padam disekat jika pemilik mempunyai rekod sewaan atau akaun portal.
 * Pemohon akaun portal yang belum diluluskan (tanpa sewaan) dipaparkan dalam senarai Permohonan sahaja.
 */
$PAGE = 'pemilik'; $TITLE = 'Pengurusan Pemilik';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'pemilik');

const PEMILIK_PER_PAGE = 10;
const PEMILIK_STATUS = ['aktif' => 'Aktif', 'tunggakan' => 'Tunggakan', 'tidak_aktif' => 'Tidak Aktif'];
/** Syarat SQL (o = owners). Tiada input pengguna dalam syarat ini. */
const PEMILIK_SQL_ARREARS = "EXISTS (SELECT 1 FROM rental_bills b JOIN rentals r ON r.id = b.rental_id
                                     WHERE r.owner_id = o.id AND b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE())";
const PEMILIK_SQL_ACTIVE = "EXISTS (SELECT 1 FROM rentals r WHERE r.owner_id = o.id AND r.status = 'active'
                                    AND r.start_date <= CURDATE() AND r.end_date >= CURDATE())";
/** Pemohon portal yang belum diluluskan & tiada sewaan — tidak dipaparkan dalam senarai pemilik. */
const PEMILIK_SQL_LISTED = "NOT (u.status IS NOT NULL AND u.status IN ('pending_otp', 'pending_approval', 'rejected')
                                 AND NOT EXISTS (SELECT 1 FROM rentals r WHERE r.owner_id = o.id))";

function pemilik_ic_fmt($ic) { $ic = (string)$ic; return strlen($ic) === 12 ? substr($ic, 0, 6) . '-' . substr($ic, 6, 2) . '-' . substr($ic, 8) : $ic; }

$filters = ['q' => trim((string)($_GET['q'] ?? '')), 'status' => isset(PEMILIK_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : ''];
$selfQs = http_build_query(array_filter($filters));
$back = 'pemilik.php' . ($selfQs ? "?$selfQs" : '');

/** WHERE + parameter untuk senarai/eksport (dipakai pada subquery x). */
function pemilik_where(array $f)
{
    $w = []; $p = [];
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        // No. KP dicari hanya jika carian kelihatan seperti nombor (cth. "780512-02"),
        // supaya teks seperti "pemohon2" tidak memadankan setiap No. KP yang mengandungi "2".
        $digits = preg_match('/^[0-9\s-]+$/', $f['q']) ? preg_replace('/\D/', '', $f['q']) : '';
        $w[] = '(x.full_name LIKE ? OR x.phone LIKE ? OR x.email LIKE ? OR x.businesses LIKE ?' . ($digits !== '' ? ' OR x.ic_no LIKE ?' : '') . ')';
        array_push($p, $like, $like, $like, $like);
        if ($digits !== '') $p[] = '%' . $digits . '%';
    }
    if ($f['status'] !== '') { $w[] = 'x.st = ?'; $p[] = $f['status']; }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p];
}
const PEMILIK_BASE = "SELECT o.*, u.email, u.status AS user_status,
        (SELECT GROUP_CONCAT(DISTINCT r.business_name ORDER BY r.status = 'active' DESC, r.end_date DESC SEPARATOR ' | ')
           FROM rentals r WHERE r.owner_id = o.id) AS businesses,
        (SELECT COUNT(DISTINCT r.premise_id) FROM rentals r WHERE r.owner_id = o.id AND r.status = 'active'
            AND r.start_date <= CURDATE() AND r.end_date >= CURDATE()) AS n_premises,
        (SELECT COUNT(*) FROM rentals r WHERE r.owner_id = o.id) AS n_rentals,
        CASE WHEN " . PEMILIK_SQL_ARREARS . " THEN 'tunggakan' WHEN " . PEMILIK_SQL_ACTIVE . " THEN 'aktif' ELSE 'tidak_aktif' END AS st
      FROM owners o LEFT JOIN users u ON u.id = o.user_id
     WHERE " . PEMILIK_SQL_LISTED;

/* ---------- Eksport CSV ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    [$where, $params] = pemilik_where($filters);
    $rows = db_run('SELECT * FROM (' . PEMILIK_BASE . ") x $where ORDER BY x.full_name", $params)->fetchAll();
    audit_log('owners.export', 'owners', null, null, ['rows' => count($rows), 'filters' => $filters]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pemilik_' . (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // BOM supaya Excel membaca UTF-8 dengan betul
    fputcsv($out, ['Nama', 'No. Kad Pengenalan', 'No. Telefon', 'E-mel', 'Alamat', 'Nama Perniagaan', 'Premis', 'Status']);
    $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v;   // elak suntikan formula Excel
    foreach ($rows as $r) {
        fputcsv($out, array_map($safe, [$r['full_name'], pemilik_ic_fmt($r['ic_no']), $r['phone'], $r['email'], $r['address'],
                                        str_replace(' | ', '; ', (string)$r['businesses']), (int)$r['n_premises'], PEMILIK_STATUS[$r['st']]]));
    }
    exit;
}

$errors = [];
$old = null;          // input borang Daftar / Kemaskini (dipaparkan semula jika ada ralat)
$openModal = null;

/** Sahkan input borang pemilik. Pulangkan [nilai bersih, ralat]. */
function pemilik_validate(array $in, $exceptId = 0)
{
    $v = [
        'full_name' => trim(preg_replace('/\s+/u', ' ', (string)($in['full_name'] ?? ''))),
        'ic_no' => preg_replace('/\D/', '', (string)($in['ic_no'] ?? '')),
        'ic_raw' => trim((string)($in['ic_no'] ?? '')),
        'phone' => trim((string)($in['phone'] ?? '')),
        'address' => trim((string)($in['address'] ?? '')),
    ];
    $e = [];
    if ($v['full_name'] === '') $e['full_name'] = 'Sila masukkan nama penuh.';
    elseif (mb_strlen($v['full_name']) > 150) $e['full_name'] = 'Nama terlalu panjang (maksimum 150 aksara).';
    if (!preg_match('/^\d{12}$/', $v['ic_no']) || !preg_match('/^[\d\s-]+$/', $v['ic_raw'])) $e['ic_no'] = 'No. kad pengenalan mesti 12 digit (cth: 780512-02-5531).';
    elseif (db_value('SELECT id FROM owners WHERE ic_no = ? AND id <> ?', [$v['ic_no'], (int)$exceptId])) $e['ic_no'] = 'No. kad pengenalan ini telah didaftarkan.';
    if ($v['phone'] === '') $e['phone'] = 'Sila masukkan no. telefon.';
    elseif (!preg_match('/^\+?[0-9][0-9\s-]{7,18}$/', $v['phone'])) $e['phone'] = 'No. telefon tidak sah (cth: 012-345 6789).';
    if (mb_strlen($v['address']) > 255) $e['address'] = 'Alamat terlalu panjang (maksimum 255 aksara).';
    unset($v['ic_raw']);
    return [$v, $e];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $me = current_user()['uid'];

    /* ---- Kelulusan pendaftaran akaun portal pemilik ---- */
    if ($action === 'approve' || $action === 'reject') {
        $ic = preg_replace('/\D/', '', (string)($_POST['id'] ?? ''));   // No. KP pemohon
        $u = strlen($ic) === 12 ? user_by_key($ic) : null;
        if (!$u || $u['role'] !== 'pemilik' || $u['status_code'] !== 'pending_approval') {
            set_flash('Permohonan tidak dijumpai atau telah diproses.', false);
        } elseif ($action === 'approve') {
            $pdo = db();
            $pdo->beginTransaction();
            db_run("UPDATE users SET status = 'active' WHERE id = ?", [$u['uid']]);
            db_run('UPDATE owners SET approved_by = ?, approved_at = NOW(), rejection_reason = NULL WHERE user_id = ?', [$me, $u['uid']]);
            db_run("INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, 'account_approved', ?, ?, 'portal.php')",
                   [$u['uid'], 'Akaun portal diluluskan', 'Akaun portal anda telah diluluskan. Anda kini boleh log masuk menggunakan e-mel dan kata laluan.']);
            audit_log('owner.approve', 'users', $u['uid'], ['status' => 'pending_approval'], ['status' => 'active']);
            $pdo->commit();
            set_flash('Akaun portal <strong>' . e($u['name']) . '</strong> telah diluluskan. Pemilik kini boleh log masuk menggunakan e-mel.');
        } else {
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($reason === '') {
                set_flash('Sila nyatakan sebab penolakan.', false);
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                db_run("UPDATE users SET status = 'rejected' WHERE id = ?", [$u['uid']]);
                db_run('UPDATE owners SET approved_by = ?, approved_at = NULL, rejection_reason = ? WHERE user_id = ?', [$me, mb_substr($reason, 0, 255), $u['uid']]);
                audit_log('owner.reject', 'users', $u['uid'], ['status' => 'pending_approval'], ['status' => 'rejected', 'reason' => $reason]);
                $pdo->commit();
                set_flash('Permohonan <strong>' . e($u['name']) . '</strong> telah ditolak.');
            }
        }
        header('Location: pemilik.php#permohonan'); exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $cur = $id ? db_row('SELECT o.*, u.status AS user_status, (SELECT COUNT(*) FROM rentals r WHERE r.owner_id = o.id) AS n_rentals
                           FROM owners o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id]) : null;

    /* ---- Padam ---- */
    if ($action === 'delete') {
        if (!$cur) {
            set_flash('Rekod pemilik tidak dijumpai.', false);
        } elseif ($cur['n_rentals'] > 0 || $cur['user_id']) {
            audit_log('owners.delete_blocked', 'owners', $id, null, ['full_name' => $cur['full_name'], 'n_rentals' => (int)$cur['n_rentals'], 'portal_account' => (bool)$cur['user_id']]);
            set_flash($cur['n_rentals'] > 0
                ? 'Pemilik ' . e($cur['full_name']) . ' mempunyai rekod sewaan dan tidak boleh dipadam.'
                : 'Pemilik ' . e($cur['full_name']) . ' mempunyai akaun portal dan tidak boleh dipadam.', false);
        } else {
            try {
                db()->beginTransaction();
                db_run('DELETE FROM owners WHERE id = ?', [$id]);
                audit_log('owners.delete', 'owners', $id, array_diff_key($cur, ['user_status' => 1, 'n_rentals' => 1]), null);
                db()->commit();
                set_flash('Pemilik ' . e($cur['full_name']) . ' telah dipadam.');
            } catch (PDOException $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[eSewaan MBAS] Padam pemilik gagal: ' . $e->getMessage());
                set_flash('Pemilik ' . e($cur['full_name']) . ' tidak dapat dipadam kerana mempunyai rekod berkaitan.', false);
            }
        }
        header("Location: $back"); exit;
    }

    /* ---- Daftar / Kemaskini ---- */
    if ($action === 'create' || $action === 'update') {
        $openModal = $action;
        [$v, $errors] = pemilik_validate($_POST, $action === 'update' ? $id : 0);
        $old = $v + ['id' => $id, 'ic_input' => trim((string)($_POST['ic_no'] ?? ''))];
        if ($action === 'update' && !$cur) $errors['full_name'] = 'Rekod pemilik tidak dijumpai.';

        if (!$errors) {
            $keys = ['full_name', 'ic_no', 'phone', 'address'];
            $vals = [$v['full_name'], $v['ic_no'], $v['phone'], $v['address'] === '' ? null : $v['address']];
            try {
                db()->beginTransaction();
                if ($action === 'create') {
                    db_run('INSERT INTO owners (full_name, ic_no, phone, address) VALUES (?, ?, ?, ?)', $vals);
                    $newId = (int)db()->lastInsertId();
                    audit_log('owners.create', 'owners', $newId, null, array_combine($keys, $vals));
                    db()->commit();
                    set_flash('Pemilik ' . e($v['full_name']) . ' telah berjaya didaftarkan.');
                    header('Location: pemilik.php?q=' . urlencode($v['ic_no'])); exit;
                }
                $before = array_map('strval', array_intersect_key($cur, array_flip($keys)));
                $after = array_map('strval', array_combine($keys, $vals));
                $changed = array_keys(array_diff_assoc($after, $before));
                if ($changed) {
                    db_run('UPDATE owners SET full_name = ?, ic_no = ?, phone = ?, address = ? WHERE id = ?', array_merge($vals, [$id]));
                    $sync = [];
                    // Akaun portal: nama & telefon disimpan juga dalam users — kemas kini bersama supaya tidak bercanggah
                    if ($cur['user_id'] && array_intersect($changed, ['full_name', 'phone'])) {
                        db_run('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$v['full_name'], $v['phone'], $cur['user_id']]);
                        $sync = ['users_synced' => (int)$cur['user_id']];
                    }
                    audit_log('owners.update', 'owners', $id, array_intersect_key($before, array_flip($changed)),
                              array_intersect_key($after, array_flip($changed)) + $sync);
                }
                db()->commit();
                set_flash($changed ? 'Maklumat pemilik ' . e($v['full_name']) . ' telah dikemaskini.'
                                   : 'Tiada perubahan pada maklumat pemilik ' . e($v['full_name']) . '.');
                header("Location: $back"); exit;
            } catch (PDOException $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[eSewaan MBAS] Simpan pemilik gagal: ' . $e->getMessage());
                if ($e->getCode() === '23000') $errors['ic_no'] = 'No. kad pengenalan ini telah didaftarkan.';
                else $errors['full_name'] = 'Maklumat pemilik tidak dapat disimpan. Sila semak semula dan cuba lagi.';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';
$pending = array_filter(users_load(), fn($u) => $u['role'] === 'pemilik' && $u['status'] === 'Menunggu');

/* ---------- Senarai pemilik ---------- */
[$where, $params] = pemilik_where($filters);
$total = (int)db_value('SELECT COUNT(*) FROM (' . PEMILIK_BASE . ") x $where", $params);
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / PEMILIK_PER_PAGE)));
$rows = db_run('SELECT * FROM (' . PEMILIK_BASE . ") x $where ORDER BY x.full_name, x.id LIMIT " . PEMILIK_PER_PAGE . ' OFFSET ' . (($page - 1) * PEMILIK_PER_PAGE), $params)->fetchAll();

// Sewaan & tunggakan bagi pemilik dalam halaman ini (untuk modal Lihat)
$rentalsBy = []; $arrearsBy = [];
if ($rows) {
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_run("SELECT r.owner_id, r.agreement_no, r.business_name, r.status, r.start_date, r.end_date, p.code, p.lot_no, l.name AS location_name
                       FROM rentals r JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                      WHERE r.owner_id IN ($in) ORDER BY r.start_date DESC", $ids)->fetchAll() as $r) {
        $label = $r['status'] === 'active' && $r['end_date'] < date('Y-m-d') ? 'Tamat' : (['pending' => 'Menunggu', 'active' => 'Aktif', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan'][$r['status']] ?? $r['status']);
        $rentalsBy[$r['owner_id']][] = ['agreement_no' => $r['agreement_no'], 'business_name' => $r['business_name'],
            'premise' => $r['code'] . ' · ' . $r['lot_no'] . ', ' . $r['location_name'],
            'period' => date('d/m/Y', strtotime($r['start_date'])) . ' – ' . date('d/m/Y', strtotime($r['end_date'])), 'status_label' => t($label)];
    }
    foreach (db_run("SELECT r.owner_id, COUNT(*) AS n, SUM(b.amount + b.late_charge) AS amt FROM rental_bills b JOIN rentals r ON r.id = b.rental_id
                      WHERE r.owner_id IN ($in) AND b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE() GROUP BY r.owner_id", $ids)->fetchAll() as $a) {
        $arrearsBy[$a['owner_id']] = $a;
    }
}
$USER_STATUS = ['active' => 'Aktif', 'inactive' => 'Tidak Aktif', 'pending_otp' => 'Menunggu', 'pending_approval' => 'Menunggu', 'rejected' => 'Ditolak', 'invited' => 'Dijemput'];

function o_err($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback d-block" data-server-error>' . e($errors[$k]) . '</div>' : ''; }
function o_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
/** Mesej lalai disembunyikan jika pelayan sudah memberi ralat untuk medan ini (satu mesej sahaja). */
function o_fb($errors, $k, $default) { return '<div class="invalid-feedback' . (isset($errors[$k]) ? ' d-none' : '') . '">' . e($default) . '</div>' . o_err($errors, $k); }
$eNew = $openModal === 'create' ? $errors : [];
$eUpd = $openModal === 'update' ? $errors : [];
$nf = $openModal === 'create' ? $old : ['full_name' => '', 'ic_input' => '', 'phone' => '', 'address' => ''];
$uf = $openModal === 'update' ? $old : ['id' => 0, 'full_name' => '', 'ic_input' => '', 'phone' => '', 'address' => ''];
$editPortal = $openModal === 'update' && !empty($cur['user_id']);
?>

<?php page_header('Pengurusan Pemilik', 'Maklumat penyewa dan pemilik perniagaan premis MBAS.',
    '<a class="btn btn-outline-mbas" href="?' . e(http_build_query(array_filter($filters) + ['export' => 'csv'])) . '"><i class="bi bi-file-earmark-excel"></i> Eksport</a>'
  . '<button class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalPemilikBaharu"><i class="bi bi-person-plus"></i> Daftar Pemilik</button>'); ?>

<?= flash() ?>

<div class="card-mbas mb-4" id="permohonan">
    <div class="card-head">
        <div><h2>Permohonan Akaun Portal <?php if ($pending): ?><span class="nav-pill ms-1" style="vertical-align:2px"><?= count($pending) ?></span><?php endif; ?></h2>
            <div class="sub">Pemilik yang mendaftar sendiri — semak No. KP dengan rekod MBAS sebelum meluluskan</div></div>
    </div>
    <?php if (!$pending): ?>
        <div class="empty-state py-4" style="border-top:1px solid var(--mbas-border)"><i class="bi bi-inbox"></i><p class="mb-0 mt-2">Tiada permohonan menunggu pengesahan.</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Pemohon</th><th>No. KP / No. Akaun</th><th>Perniagaan</th><th>Tarikh Daftar</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($pending as $pid => $p):
                $w = array_values(array_filter(explode(' ', $p['name']), fn($x) => !in_array(strtolower($x), ['bin', 'binti'])));
                $pi = strtoupper(substr($w[0] ?? '', 0, 1) . substr($w[1] ?? '', 0, 1)); ?>
                <tr>
                    <td><div class="d-flex align-items-center gap-3"><span class="mini-avatar" style="background:#FEF7E0;color:#8A6A00"><?= e($pi) ?></span>
                        <div><div class="cell-main"><?= e($p['name']) ?></div><div class="cell-sub"><?= e($p['phone'] ?? '') ?> · <?= e($p['email']) ?></div></div></div></td>
                    <td><div class="mono small"><?= e($p['ic']) ?></div><?php if ($p['akaun'] !== ''): ?><div class="mono small text-mbas"><?= e($p['akaun']) ?></div><?php endif; ?></td>
                    <td><?= $p['unit'] !== '' ? e($p['unit']) : '—' ?></td>
                    <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($p['created'])) ?></td>
                    <td>
                        <div class="row-actions">
                            <form method="post" class="d-inline" onsubmit="return confirm('Luluskan akaun portal untuk <?= e($p['name']) ?>?')">
                                <?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= e($pid) ?>">
                                <button class="btn btn-mbas btn-sm"><i class="bi bi-check-lg"></i> Lulus</button>
                            </form>
                            <button class="btn btn-outline-mbas btn-sm" style="color:var(--mbas-red)" data-reject data-id="<?= e($pid) ?>" data-name="<?= e($p['name']) ?>"><i class="bi bi-x-lg"></i> Tolak</button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="modalTolak" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" id="tolakId">
            <div class="modal-header"><div><h5 class="modal-title fw-bold">Tolak Permohonan</h5><div class="small text-muted" id="tolakName"></div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body px-4">
                <label class="form-label" for="reason">Sebab Penolakan</label>
                <textarea class="form-control" id="reason" name="reason" rows="3" required maxlength="300" placeholder="cth: No. kad pengenalan tidak sepadan dengan rekod penyewa MBAS."></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-danger"><i class="bi bi-x-lg"></i> Tolak Permohonan</button></div>
        </form>
    </div>
</div>

<div class="card-mbas">
    <form class="filter-bar" method="get" action="pemilik.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari nama, No. KP atau syarikat..."></div>
        <select class="form-select" name="status" aria-label="Status">
            <option value="">Semua Status</option>
            <?php foreach (PEMILIK_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $filters['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if (array_filter($filters)): ?><a href="pemilik.php" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Pemilik</th><th>No. Kad Pengenalan</th><th>No. Telefon</th><th>Nama Perniagaan</th><th class="text-center">Premis</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="7"><i class="bi bi-inbox me-1"></i> <?= array_filter($filters) ? 'Tiada rekod sepadan dengan carian atau penapis.' : 'Tiada rekod pemilik.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $nameWords = array_values(array_filter(explode(' ', $r['full_name']), fn($x) => !in_array(strtolower($x), ['bin', 'binti', 'a/l', 'a/p'])));
                $ini = strtoupper(mb_substr($nameWords[0] ?? '', 0, 1) . mb_substr($nameWords[1] ?? '', 0, 1));
                $biz = $r['businesses'] ? explode(' | ', $r['businesses']) : [];
                $arr = $arrearsBy[$r['id']] ?? null;
                $data = [
                    'id' => (int)$r['id'], 'full_name' => $r['full_name'], 'ic_no' => $r['ic_no'], 'ic_label' => pemilik_ic_fmt($r['ic_no']),
                    'phone' => $r['phone'], 'address' => $r['address'], 'email' => $r['email'],
                    'portal' => $r['user_id'] ? t($USER_STATUS[$r['user_status']] ?? $r['user_status']) : null,
                    'has_portal' => (bool)$r['user_id'], 'n_rentals' => (int)$r['n_rentals'], 'n_premises' => (int)$r['n_premises'],
                    'status_label' => t(PEMILIK_STATUS[$r['st']]),
                    'arrears' => $arr ? rm($arr['amt']) . ' (' . (int)$arr['n'] . ' bil)' : null,
                    'rentals' => $rentalsBy[$r['id']] ?? [],
                    'created' => date('d/m/Y', strtotime($r['created_at'])), 'updated' => date('d/m/Y H:i', strtotime($r['updated_at'])),
                ]; ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <span class="mini-avatar"><?= e($ini) ?></span>
                            <div class="cell-main"><?= e($r['full_name']) ?></div>
                        </div>
                    </td>
                    <td class="mono"><?= e(pemilik_ic_fmt($r['ic_no'])) ?></td>
                    <td><?= e($r['phone'] ?? '—') ?></td>
                    <td><?= $biz ? e($biz[0]) . (count($biz) > 1 ? ' <span class="text-muted small">+' . (count($biz) - 1) . '</span>' : '') : '—' ?></td>
                    <td class="text-center"><span class="chip"><?= (int)$r['n_premises'] ?></span></td>
                    <td><?= status_badge(PEMILIK_STATUS[$r['st']]) ?></td>
                    <td>
                        <div class="row-actions" data-pemilik="<?= e(json_encode($data, JSON_UNESCAPED_UNICODE)) ?>">
                            <button type="button" class="btn-icon" title="Lihat" data-pemilik-view><i class="bi bi-eye"></i></button>
                            <button type="button" class="btn-icon" title="Kemaskini" data-pemilik-edit><i class="bi bi-pencil"></i></button>
                            <form method="post" action="<?= e($back) ?>" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="button" class="btn-icon danger" title="Padam" data-pemilik-delete><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, PEMILIK_PER_PAGE) ?>
</div>

<!-- Modal Daftar Pemilik -->
<div class="modal fade" id="modalPemilikBaharu" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="pemilik.php" novalidate id="pemilikBaharuForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Daftar Pemilik Baharu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="n_name">Nama Penuh <span class="req">*</span></label><input class="form-control<?= o_inv($eNew, 'full_name') ?>" id="n_name" name="full_name" value="<?= e($nf['full_name']) ?>" required maxlength="150" placeholder="cth: Mohd Ahmad bin Ismail"><?= o_fb($eNew, 'full_name', 'Sila masukkan nama penuh.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_ic">No. Kad Pengenalan <span class="req">*</span></label><input class="form-control mono<?= o_inv($eNew, 'ic_no') ?>" id="n_ic" name="ic_no" value="<?= e($nf['ic_input']) ?>" required maxlength="14" inputmode="numeric" pattern="[0-9]{6}-?[0-9]{2}-?[0-9]{4}" placeholder="780512-02-5531" data-ic><?= o_fb($eNew, 'ic_no', 'No. kad pengenalan mesti 12 digit (cth: 780512-02-5531).') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_phone">No. Telefon <span class="req">*</span></label><input class="form-control<?= o_inv($eNew, 'phone') ?>" id="n_phone" name="phone" value="<?= e($nf['phone']) ?>" required maxlength="20" pattern="\+?[0-9][0-9\s\-]{7,18}" placeholder="012-345 6789"><?= o_fb($eNew, 'phone', 'No. telefon tidak sah (cth: 012-345 6789).') ?></div>
                    <div class="col-12"><label class="form-label" for="n_addr">Alamat</label><input class="form-control<?= o_inv($eNew, 'address') ?>" id="n_addr" name="address" value="<?= e($nf['address']) ?>" maxlength="255" placeholder="cth: No. 12, Jalan Langgar, Alor Setar, Kedah"><?= o_fb($eNew, 'address', 'Alamat terlalu panjang (maksimum 255 aksara).') ?></div>
                    <div class="col-12"><div class="form-text">Pemilik yang didaftar di sini boleh dipilih semasa mendaftar perjanjian sewaan. Akaun portal boleh dimohon sendiri oleh pemilik melalui halaman Daftar Akaun menggunakan No. KP yang sama.</div></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal" data-cancel>Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal butiran pemilik -->
<div class="modal fade" id="modalPemilikView" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Maklumat Pemilik</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="info-grid">
                    <div><dt>Nama Penuh</dt><dd data-v="full_name"></dd></div>
                    <div><dt>No. Kad Pengenalan</dt><dd class="mono" data-v="ic_label"></dd></div>
                    <div><dt>No. Telefon</dt><dd data-v="phone"></dd></div>
                    <div><dt>E-mel</dt><dd data-v="email"></dd></div>
                    <div><dt>Alamat</dt><dd data-v="address"></dd></div>
                    <div><dt>Status</dt><dd data-v="status_label"></dd></div>
                    <div><dt>Akaun Portal</dt><dd data-v="portal"></dd></div>
                    <div><dt>Tunggakan</dt><dd data-v="arrears"></dd></div>
                    <div><dt>Premis</dt><dd data-v="n_premises"></dd></div>
                    <div><dt>Dikemaskini</dt><dd data-v="updated"></dd></div>
                </dl>
                <h6 class="fw-bold mt-4 mb-2">Rekod Sewaan</h6>
                <div class="table-responsive">
                    <table class="table table-mbas mb-0">
                        <thead><tr><th>No. Perjanjian</th><th>Perniagaan</th><th>Premis</th><th>Tempoh</th><th>Status</th></tr></thead>
                        <tbody id="pemilikViewRentals"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-mbas" id="pemilikViewEdit"><i class="bi bi-pencil"></i> Kemaskini</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal kemaskini pemilik -->
<div class="modal fade" id="modalPemilik" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="<?= e($back) ?>" novalidate id="pemilikForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?= (int)$uf['id'] ?>">
            <div class="modal-header">
                <h5 class="modal-title">Kemaskini Pemilik</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="u_name">Nama Penuh <span class="req">*</span></label><input class="form-control<?= o_inv($eUpd, 'full_name') ?>" id="u_name" name="full_name" value="<?= e($uf['full_name']) ?>" required maxlength="150"><?= o_fb($eUpd, 'full_name', 'Sila masukkan nama penuh.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="u_ic">No. Kad Pengenalan <span class="req">*</span></label><input class="form-control mono<?= o_inv($eUpd, 'ic_no') ?>" id="u_ic" name="ic_no" value="<?= e($uf['ic_input']) ?>" required maxlength="14" inputmode="numeric" pattern="[0-9]{6}-?[0-9]{2}-?[0-9]{4}" data-ic><?= o_fb($eUpd, 'ic_no', 'No. kad pengenalan mesti 12 digit (cth: 780512-02-5531).') ?></div>
                    <div class="col-md-6"><label class="form-label" for="u_phone">No. Telefon <span class="req">*</span></label><input class="form-control<?= o_inv($eUpd, 'phone') ?>" id="u_phone" name="phone" value="<?= e($uf['phone']) ?>" required maxlength="20" pattern="\+?[0-9][0-9\s\-]{7,18}"><?= o_fb($eUpd, 'phone', 'No. telefon tidak sah (cth: 012-345 6789).') ?></div>
                    <div class="col-12"><label class="form-label" for="u_addr">Alamat</label><input class="form-control<?= o_inv($eUpd, 'address') ?>" id="u_addr" name="address" value="<?= e($uf['address']) ?>" maxlength="255"><?= o_fb($eUpd, 'address', 'Alamat terlalu panjang (maksimum 255 aksara).') ?></div>
                    <div class="col-12"><div class="form-text" id="u_portal_note"<?= $editPortal ? '' : ' hidden' ?>>Pemilik ini mempunyai akaun portal. Nama dan no. telefon akaun portal turut dikemas kini. E-mel log masuk tidak diubah di sini.</div></div>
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
    document.querySelectorAll('[data-reject]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('tolakId').value = b.dataset.id;
            document.getElementById('tolakName').textContent = b.dataset.name;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTolak')).show();
        });
    });

    var form = document.getElementById('pemilikForm'), modalEl = document.getElementById('modalPemilik');
    var nform = document.getElementById('pemilikBaharuForm'), nmodalEl = document.getElementById('modalPemilikBaharu');
    var viewEl = document.getElementById('modalPemilikView'), current = null, EMPTY = '—';
    function data(btn) { return JSON.parse(btn.closest('[data-pemilik]').getAttribute('data-pemilik')); }
    function clearServerError(ev) {
        var box = ev.target.closest('[class*=col-]'), s = box && box.querySelector('[data-server-error]');
        if (!s) return;
        s.remove(); ev.target.classList.remove('is-invalid');
        var d = box.querySelector('.invalid-feedback.d-none'); if (d) d.classList.remove('d-none');
    }
    [form, nform].forEach(function (f) { f.addEventListener('input', clearServerError); f.addEventListener('change', clearServerError); });
    // Format No. KP semasa menaip: 780512-02-5531
    document.querySelectorAll('[data-ic]').forEach(function (ic) {
        ic.addEventListener('input', function () {
            var d = ic.value.replace(/\D/g, String()).slice(0, 12), o = d.slice(0, 6);
            if (d.length > 6) o += '-' + d.slice(6, 8);
            if (d.length > 8) o += '-' + d.slice(8);
            ic.value = o;
        });
    });

    function fill(r) {
        form.reset(); form.classList.remove('was-validated');
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('[data-server-error]').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.invalid-feedback.d-none').forEach(function (el) { el.classList.remove('d-none'); });
        form.elements.id.value = r.id;
        form.elements.full_name.value = r.full_name;
        form.elements.ic_no.value = r.ic_label;
        form.elements.phone.value = r.phone || String();
        form.elements.address.value = r.address || String();
        document.getElementById('u_portal_note').hidden = !r.has_portal;
    }
    function cell(text, cls) { var td = document.createElement('td'); td.textContent = text; if (cls) td.className = cls; return td; }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-pemilik-view], [data-pemilik-edit], [data-pemilik-delete]');
        if (!b) return;
        var r = data(b);
        if (b.hasAttribute('data-pemilik-view')) {
            current = r;
            viewEl.querySelectorAll('[data-v]').forEach(function (el) { var v = r[el.getAttribute('data-v')]; el.textContent = (v === null || v === undefined || v === String()) ? EMPTY : v; });
            var tb = document.getElementById('pemilikViewRentals'); tb.innerHTML = String();
            if (!r.rentals.length) {
                var tr = document.createElement('tr'); tr.className = 'table-empty'; var td = cell('Tiada rekod sewaan.'); td.colSpan = 5; tr.appendChild(td); tb.appendChild(tr);
            }
            r.rentals.forEach(function (x) {
                var tr = document.createElement('tr');
                [cell(x.agreement_no, 'mono'), cell(x.business_name), cell(x.premise), cell(x.period, 'small'), cell(x.status_label)].forEach(function (c) { tr.appendChild(c); });
                tb.appendChild(tr);
            });
            bootstrap.Modal.getOrCreateInstance(viewEl).show();
        } else if (b.hasAttribute('data-pemilik-edit')) {
            fill(r); bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            if (r.n_rentals > 0) { mbasToast('Pemilik {name} mempunyai rekod sewaan dan tidak boleh dipadam.'.replace('{name}', r.full_name), false); return; }
            if (r.has_portal) { mbasToast('Pemilik {name} mempunyai akaun portal dan tidak boleh dipadam.'.replace('{name}', r.full_name), false); return; }
            var f = b.closest('form');
            mbasConfirm({ title: 'Padam Pemilik', text: 'Padam pemilik {name} ({ic})? Tindakan ini tidak boleh dibatalkan.'.replace('{name}', r.full_name).replace('{ic}', r.ic_label) }, function () { f.submit(); });
        }
    });
    document.getElementById('pemilikViewEdit').addEventListener('click', function () {
        bootstrap.Modal.getOrCreateInstance(viewEl).hide();
        fill(current); bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
<?php if ($errors && $openModal === 'update'): ?>
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
<?php elseif ($errors && $openModal === 'create'): ?>
    bootstrap.Modal.getOrCreateInstance(nmodalEl).show();
<?php endif; ?>
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
