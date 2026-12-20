<?php
/**
 * Pengurusan Sewaan (pangkalan data).
 * Akses: Super Admin, atau Admin dengan modul `sewaan`.
 *
 * Tindakan (POST + CSRF): create, update, delete.
 *  - Sewaan Baharu: pemilik & premis dari database; premis yang sudah ada sewaan aktif/permohonan
 *    dalam tempoh yang bertindih tidak dibenarkan. Status awal: Menunggu (permohonan) atau Aktif.
 *  - Kemaskini: nama perniagaan, tempoh, sewa, deposit dan status. No. perjanjian, no. akaun,
 *    premis dan pemilik tidak diubah di sini.
 *  - Padam: hanya jika sewaan tiada bil, bayaran atau notis tunggakan (FK RESTRICT);
 *    jika ada, tukar status kepada Ditamatkan.
 *  - Status premis diselaraskan secara automatik: ada sewaan aktif → Disewa; tiada → Kosong.
 * Tab (GET ?tab=): semua, aktif, hampir, baharu, tamat — bersama carian (q) dan lokasi.
 */
$PAGE = 'sewaan'; $TITLE = 'Pengurusan Sewaan';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF, 'sewaan');
require_once __DIR__ . '/includes/notif.php';

const SEWAAN_STATUS = ['pending' => 'Menunggu', 'active' => 'Aktif', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan'];
const SEWAAN_NEW_STATUS = ['pending' => 'Menunggu', 'active' => 'Aktif'];   // status yang dibenarkan untuk perjanjian baharu
const SEWAAN_HAMPIR_TAMAT_HARI = 60;
const SEWAAN_PER_PAGE = 10;
/** Tab → syarat SQL (r = rentals). Tiada input pengguna dalam syarat ini. */
const SEWAAN_TABS = [
    'semua'  => ['Semua', '1=1'],
    'aktif'  => ['Aktif', "r.status = 'active' AND r.end_date >= CURDATE()"],
    'hampir' => ['Hampir Tamat', "r.status = 'active' AND r.end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 60 DAY"],
    'baharu' => ['Permohonan Baharu', "r.status = 'pending'"],
    'tamat'  => ['Tamat', "(r.status IN ('expired', 'terminated') OR (r.status = 'active' AND r.end_date < CURDATE()))"],
];

/** Label status paparan: aktif & tamat dalam 60 hari = Hampir Tamat; aktif tetapi tarikh tamat sudah lepas = Tamat. */
function sewaan_label(array $r)
{
    if ($r['status'] === 'active' && $r['days_left'] !== null) {
        if ((int)$r['days_left'] < 0) return 'Tamat';
        if ((int)$r['days_left'] <= SEWAAN_HAMPIR_TAMAT_HARI) return 'Hampir Tamat';
    }
    return SEWAAN_STATUS[$r['status']] ?? $r['status'];
}
/**
 * Selaraskan status premis dengan rekod sewaannya. Status Penyelenggaraan/Tidak Aktif tidak disentuh.
 *  - Disewa: sekurang-kurangnya satu sewaan Aktif yang meliputi tarikh hari ini (mula <= hari ini <= tamat).
 *  - Kosong: tiada sewaan Aktif yang meliputi tarikh hari ini.
 */
function sewaan_sync_premise($premiseId)
{
    $p = db_row('SELECT id, status, (SELECT COUNT(*) FROM rentals r WHERE r.premise_id = p.id AND r.status = \'active\'
                        AND r.start_date <= CURDATE() AND r.end_date >= CURDATE()) AS n_active FROM premises p WHERE p.id = ?', [$premiseId]);
    if (!$p || in_array($p['status'], ['maintenance', 'inactive'], true)) return;
    $new = $p['n_active'] > 0 ? 'rented' : 'vacant';
    if ($new !== $p['status']) {
        db_run('UPDATE premises SET status = ? WHERE id = ?', [$new, $premiseId]);
        audit_log('premises.status_sync', 'premises', (int)$premiseId, ['status' => $p['status']], ['status' => $new]);
    }
}
function sewaan_date($s)
{
    $d = DateTime::createFromFormat('!Y-m-d', (string)$s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}
/** Sewaan aktif / permohonan lain pada premis yang sama dengan tempoh bertindih. */
function sewaan_overlap($premiseId, $start, $end, $exceptId = 0)
{
    return db_row('SELECT agreement_no, start_date, end_date, status FROM rentals
                    WHERE premise_id = ? AND id <> ? AND status IN (\'active\', \'pending\')
                      AND start_date <= ? AND end_date >= ? ORDER BY start_date LIMIT 1', [$premiseId, $exceptId, $end, $start]);
}
function sewaan_next_agreement()
{
    $y = date('Y');
    $n = (int)db_value("SELECT MAX(CAST(SUBSTRING(agreement_no, 9) AS UNSIGNED)) FROM rentals WHERE agreement_no LIKE ?", ["SW-$y-%"]);
    return sprintf('SW-%s-%04d', $y, $n + 1);
}
function sewaan_next_account()
{
    $n = (int)db_value("SELECT MAX(CAST(SUBSTRING(account_no, 4) AS UNSIGNED)) FROM rentals WHERE account_no REGEXP '^AK-[0-9]{6}$'");
    return sprintf('AK-%06d', max($n + 1, 100001));
}
/** Pemilik yang layak: didaftar terus oleh MBAS (tiada akaun portal) atau akaun portal aktif. */
function sewaan_owners()
{
    return db_run('SELECT o.id, o.full_name, o.ic_no FROM owners o LEFT JOIN users u ON u.id = o.user_id
                    WHERE o.user_id IS NULL OR u.status = \'active\' ORDER BY o.full_name')->fetchAll();
}

$tab = isset(SEWAAN_TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'semua';
$filters = ['q' => trim((string)($_GET['q'] ?? '')), 'lokasi' => (int)($_GET['lokasi'] ?? 0)];
$selfQs = http_build_query(array_filter(['tab' => $tab === 'semua' ? null : $tab] + $filters));
$back = 'sewaan.php' . ($selfQs ? "?$selfQs" : '');

$errors = [];
$old = null;          // input Kemaskini
$new = null;          // input Sewaan Baharu
$openModal = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $cur = $id ? db_row('SELECT r.*,
                                (SELECT COUNT(*) FROM rental_bills b WHERE b.rental_id = r.id) AS n_bills,
                                (SELECT COUNT(*) FROM payments y WHERE y.rental_id = r.id) AS n_payments,
                                (SELECT COUNT(*) FROM arrears_notices n WHERE n.rental_id = r.id) AS n_notices
                           FROM rentals r WHERE r.id = ?', [$id]) : null;
    $money = '/^\d{1,8}(\.\d{1,2})?$/';

    if ($action === 'delete') {
        if (!$cur) {
            set_flash('Rekod sewaan tidak dijumpai.', false);
        } elseif ($cur['n_bills'] + $cur['n_payments'] + $cur['n_notices'] > 0) {
            // Percubaan yang disekat turut direkodkan dalam audit log
            audit_log('rentals.delete_blocked', 'rentals', $id, null, ['agreement_no' => $cur['agreement_no'],
                'n_bills' => (int)$cur['n_bills'], 'n_payments' => (int)$cur['n_payments'], 'n_notices' => (int)$cur['n_notices']]);
            set_flash('Sewaan ' . $cur['agreement_no'] . ' mempunyai rekod bil, bayaran atau notis dan tidak boleh dipadam. Tukar status kepada Ditamatkan sebagai ganti.', false);
        } else {
            try {
                db()->beginTransaction();
                db_run('DELETE FROM rentals WHERE id = ?', [$id]);
                audit_log('rentals.delete', 'rentals', $id, $cur, null);
                sewaan_sync_premise($cur['premise_id']);
                db()->commit();
                set_flash('Sewaan ' . $cur['agreement_no'] . ' telah dipadam.');
            } catch (PDOException $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[eSewaan MBAS] Padam sewaan gagal: ' . $e->getMessage());
                set_flash('Sewaan ' . $cur['agreement_no'] . ' tidak dapat dipadam kerana mempunyai rekod berkaitan.', false);
            }
        }
        header("Location: $back"); exit;
    }

    if ($action === 'create') {
        $openModal = 'create';
        $new = [
            'owner_id' => (int)($_POST['owner_id'] ?? 0),
            'premise_id' => (int)($_POST['premise_id'] ?? 0),
            'agreement_no' => strtoupper(trim((string)($_POST['agreement_no'] ?? ''))),
            'account_no' => strtoupper(trim((string)($_POST['account_no'] ?? ''))),
            'business_name' => trim((string)($_POST['business_name'] ?? '')),
            'start_date' => trim((string)($_POST['start_date'] ?? '')),
            'end_date' => trim((string)($_POST['end_date'] ?? '')),
            'monthly_rent' => trim((string)($_POST['monthly_rent'] ?? '')),
            'deposit' => trim((string)($_POST['deposit'] ?? '')),
            'status' => (string)($_POST['status'] ?? ''),
        ];
        $owner = $new['owner_id'] ? db_row('SELECT o.id FROM owners o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ? AND (o.user_id IS NULL OR u.status = \'active\')', [$new['owner_id']]) : null;
        if (!$owner) $errors['owner_id'] = 'Sila pilih pemilik yang sah.';
        $prem = $new['premise_id'] ? db_row('SELECT id, status FROM premises WHERE id = ?', [$new['premise_id']]) : null;
        if (!$prem) $errors['premise_id'] = 'Sila pilih premis.';
        elseif (in_array($prem['status'], ['maintenance', 'inactive'], true)) $errors['premise_id'] = 'Premis ini dalam penyelenggaraan atau tidak aktif dan tidak boleh disewa.';

        if (!preg_match('/^SW-\d{4}-\d{4}$/', $new['agreement_no'])) $errors['agreement_no'] = 'No. perjanjian mesti dalam format SW-0000-0000.';
        elseif (db_value('SELECT id FROM rentals WHERE agreement_no = ?', [$new['agreement_no']])) $errors['agreement_no'] = 'No. perjanjian ini telah digunakan.';
        if (!preg_match('/^AK-\d{6}$/', $new['account_no'])) $errors['account_no'] = 'No. akaun sewaan mesti dalam format AK-000000.';
        elseif (db_value('SELECT id FROM rentals WHERE account_no = ?', [$new['account_no']])) $errors['account_no'] = 'No. akaun sewaan ini telah digunakan.';

        if ($new['business_name'] === '') $errors['business_name'] = 'Sila masukkan nama perniagaan.';
        elseif (mb_strlen($new['business_name']) > 150) $errors['business_name'] = 'Nama perniagaan terlalu panjang (maksimum 150 aksara).';
        $s = sewaan_date($new['start_date']); $t = sewaan_date($new['end_date']);
        if (!$s) $errors['start_date'] = 'Sila masukkan tarikh mula yang sah.';
        if (!$t) $errors['end_date'] = 'Sila masukkan tarikh tamat yang sah.';
        elseif ($s && $t <= $s) $errors['end_date'] = 'Tarikh tamat mesti selepas tarikh mula.';
        if (!preg_match($money, $new['monthly_rent']) || (float)$new['monthly_rent'] <= 0) $errors['monthly_rent'] = 'Sila masukkan kadar sewa yang sah (cth: 450.00).';
        if (!preg_match($money, $new['deposit'])) $errors['deposit'] = 'Sila masukkan deposit yang sah (cth: 1350.00).';
        if (!isset(SEWAAN_NEW_STATUS[$new['status']])) $errors['status'] = 'Sila pilih status Menunggu atau Aktif.';
        elseif ($new['status'] === 'active' && $t && $t < date('Y-m-d')) $errors['status'] = 'Sewaan aktif mesti masih dalam tempoh. Tarikh tamat sudah lepas.';

        if ($prem && $s && $t && !isset($errors['premise_id']) && ($o = sewaan_overlap($prem['id'], $s, $t))) {
            $errors['premise_id'] = 'Premis ini sudah mempunyai sewaan aktif atau permohonan dalam tempoh yang bertindih (' . $o['agreement_no'] . ': '
                . date('d/m/Y', strtotime($o['start_date'])) . ' – ' . date('d/m/Y', strtotime($o['end_date'])) . ').';
        }

        if (!$errors) {
            $keys = ['agreement_no', 'account_no', 'premise_id', 'owner_id', 'business_name', 'start_date', 'end_date', 'monthly_rent', 'deposit', 'status'];
            $vals = [$new['agreement_no'], $new['account_no'], $prem['id'], $owner['id'], $new['business_name'], $s, $t,
                     number_format((float)$new['monthly_rent'], 2, '.', ''), number_format((float)$new['deposit'], 2, '.', ''), $new['status']];
            try {
                db()->beginTransaction();
                // Kunci baris premis supaya dua pendaftaran serentak tidak bertindih
                db_run('SELECT id FROM premises WHERE id = ? FOR UPDATE', [$prem['id']]);
                if ($o = sewaan_overlap($prem['id'], $s, $t)) throw new RuntimeException('overlap:' . $o['agreement_no']);
                db_run('INSERT INTO rentals (agreement_no, account_no, premise_id, owner_id, business_name, start_date, end_date, monthly_rent, deposit, status, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [current_user()['uid']]));
                $newId = (int)db()->lastInsertId();
                audit_log('rentals.create', 'rentals', $newId, null, array_combine($keys, $vals));
                notif_rental_created($newId);   // hanya jika tetapan notif_auto aktif
                sewaan_sync_premise($prem['id']);
                db()->commit();
                set_flash('Perjanjian sewaan ' . $new['agreement_no'] . ' telah berjaya didaftarkan.');
                header('Location: sewaan.php' . ($new['status'] === 'pending' ? '?tab=baharu' : '')); exit;
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[eSewaan MBAS] Daftar sewaan gagal: ' . $e->getMessage());
                $errors[str_starts_with($e->getMessage(), 'overlap:') ? 'premise_id' : 'agreement_no'] = str_starts_with($e->getMessage(), 'overlap:')
                    ? 'Premis ini sudah mempunyai sewaan aktif atau permohonan dalam tempoh yang bertindih.'
                    : 'Perjanjian sewaan tidak dapat disimpan. Sila semak semula dan cuba lagi.';
            }
        }
    }

    if ($action === 'update') {
        $openModal = 'update';
        $old = [
            'id' => $id,
            'business_name' => trim((string)($_POST['business_name'] ?? '')),
            'start_date' => trim((string)($_POST['start_date'] ?? '')),
            'end_date' => trim((string)($_POST['end_date'] ?? '')),
            'monthly_rent' => trim((string)($_POST['monthly_rent'] ?? '')),
            'deposit' => trim((string)($_POST['deposit'] ?? '')),
            'status' => (string)($_POST['status'] ?? ''),
        ];
        if (!$cur) $errors['business_name'] = 'Rekod sewaan tidak dijumpai.';
        if ($old['business_name'] === '') $errors['business_name'] = $errors['business_name'] ?? 'Sila masukkan nama perniagaan.';
        elseif (mb_strlen($old['business_name']) > 150) $errors['business_name'] = 'Nama perniagaan terlalu panjang (maksimum 150 aksara).';
        $s = sewaan_date($old['start_date']); $t = sewaan_date($old['end_date']);
        if (!$s) $errors['start_date'] = 'Sila masukkan tarikh mula yang sah.';
        if (!$t) $errors['end_date'] = 'Sila masukkan tarikh tamat yang sah.';
        elseif ($s && $t <= $s) $errors['end_date'] = 'Tarikh tamat mesti selepas tarikh mula.';
        if (!preg_match($money, $old['monthly_rent']) || (float)$old['monthly_rent'] <= 0) $errors['monthly_rent'] = 'Sila masukkan kadar sewa yang sah (cth: 450.00).';
        if (!preg_match($money, $old['deposit'])) $errors['deposit'] = 'Sila masukkan deposit yang sah (cth: 1350.00).';
        if (!isset(SEWAAN_STATUS[$old['status']])) $errors['status'] = 'Sila pilih status yang sah.';
        elseif ($old['status'] === 'active' && $t && $t < date('Y-m-d')) $errors['status'] = 'Sewaan aktif mesti masih dalam tempoh. Tarikh tamat sudah lepas.';

        // Semakan tempoh bertindih yang sama seperti Sewaan Baharu (sewaan Aktif & permohonan lain, kecuali rekod ini)
        $mayOverlap = $cur && $s && $t && in_array($old['status'], ['active', 'pending'], true) && !isset($errors['end_date']);
        if ($mayOverlap && !isset($errors['status']) && ($o = sewaan_overlap($cur['premise_id'], $s, $t, $id))) {
            $errors['status'] = 'Premis ini sudah mempunyai sewaan aktif atau permohonan dalam tempoh yang bertindih (' . $o['agreement_no'] . ': '
                . date('d/m/Y', strtotime($o['start_date'])) . ' – ' . date('d/m/Y', strtotime($o['end_date'])) . ').';
        }

        if (!$errors) {
            $keys = ['business_name', 'start_date', 'end_date', 'monthly_rent', 'deposit', 'status'];
            $vals = [$old['business_name'], $s, $t, number_format((float)$old['monthly_rent'], 2, '.', ''), number_format((float)$old['deposit'], 2, '.', ''), $old['status']];
            $before = array_map('strval', array_intersect_key(array_merge(array_flip($keys), $cur), array_flip($keys)));
            $after = array_map('strval', array_combine($keys, $vals));
            $changed = array_keys(array_diff_assoc($after, $before));
            try {
                db()->beginTransaction();
                // Kunci baris premis supaya kemaskini & pendaftaran serentak tidak bertindih
                db_run('SELECT id FROM premises WHERE id = ? FOR UPDATE', [$cur['premise_id']]);
                if ($mayOverlap && ($o = sewaan_overlap($cur['premise_id'], $s, $t, $id))) throw new RuntimeException('overlap:' . $o['agreement_no']);
                if ($changed) {
                    db_run('UPDATE rentals SET business_name = ?, start_date = ?, end_date = ?, monthly_rent = ?, deposit = ?, status = ? WHERE id = ?', array_merge($vals, [$id]));
                    audit_log('rentals.update', 'rentals', $id, array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
                    notif_rental_updated($id, $before, $after);   // hanya jika tetapan notif_auto aktif
                }
                // Status premis diselaraskan setiap kali disimpan (status atau tempoh mungkin berubah)
                sewaan_sync_premise($cur['premise_id']);
                db()->commit();
                set_flash($changed ? 'Maklumat sewaan ' . $cur['agreement_no'] . ' telah dikemaskini.'
                                   : 'Tiada perubahan pada maklumat sewaan ' . $cur['agreement_no'] . '.');
                header("Location: $back"); exit;
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[eSewaan MBAS] Kemaskini sewaan gagal: ' . $e->getMessage());
                if (str_starts_with($e->getMessage(), 'overlap:')) $errors['status'] = 'Premis ini sudah mempunyai sewaan aktif atau permohonan dalam tempoh yang bertindih.';
                else $errors['business_name'] = 'Maklumat sewaan tidak dapat disimpan. Sila semak semula dan cuba lagi.';
            }
        }
    }
}

require __DIR__ . '/includes/header.php';

/* ---------- Senarai mengikut tab + carian + lokasi ---------- */
$w = []; $p = [];
if ($filters['q'] !== '') {
    $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
    $w[] = '(r.agreement_no LIKE ? OR r.account_no LIKE ? OR r.business_name LIKE ? OR o.full_name LIKE ? OR p.lot_no LIKE ? OR p.code LIKE ? OR l.name LIKE ?)';
    array_push($p, $like, $like, $like, $like, $like, $like, $like);
}
if ($filters['lokasi']) { $w[] = 'p.location_id = ?'; $p[] = $filters['lokasi']; }
$base = 'FROM rentals r JOIN owners o ON o.id = r.owner_id JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id';
$whereF = $w ? implode(' AND ', $w) : '1=1';

// Bilangan setiap tab (mengikut carian & lokasi semasa)
$countSql = implode(', ', array_map(fn($k, $v) => 'COALESCE(SUM(' . $v[1] . '), 0) AS ' . $k, array_keys(SEWAAN_TABS), SEWAAN_TABS));
$tabCounts = db_row("SELECT $countSql $base WHERE $whereF", $p);

$total = (int)$tabCounts[$tab];
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / SEWAAN_PER_PAGE)));
$rows = db_run('SELECT r.*, DATEDIFF(r.end_date, CURDATE()) AS days_left,
                       o.full_name, o.ic_no, o.phone, u.email,
                       p.code AS premise_code, p.lot_no, l.name AS location_name,
                       (SELECT COUNT(*) FROM rental_bills b WHERE b.rental_id = r.id) AS n_bills,
                       (SELECT COUNT(*) FROM payments y WHERE y.rental_id = r.id) AS n_payments,
                       (SELECT COUNT(*) FROM arrears_notices n WHERE n.rental_id = r.id) AS n_notices
                  ' . $base . ' LEFT JOIN users u ON u.id = o.user_id
                 WHERE ' . $whereF . ' AND ' . SEWAAN_TABS[$tab][1] . '
                 ORDER BY r.start_date DESC, r.id DESC LIMIT ' . SEWAAN_PER_PAGE . ' OFFSET ' . (($page - 1) * SEWAAN_PER_PAGE), $p)->fetchAll();
$locations = db_run('SELECT id, name FROM locations ORDER BY name')->fetchAll();

// Pilihan borang Sewaan Baharu
$owners = sewaan_owners();
$premList = db_run('SELECT p.id, p.code, p.lot_no, p.status, p.monthly_rent, l.name AS location_name,
                           (SELECT GROUP_CONCAT(CONCAT(r.agreement_no, \' \', DATE_FORMAT(r.start_date, \'%d/%m/%Y\'), \'–\', DATE_FORMAT(r.end_date, \'%d/%m/%Y\')) ORDER BY r.start_date SEPARATOR \'; \')
                              FROM rentals r WHERE r.premise_id = p.id AND r.status IN (\'active\', \'pending\')) AS busy
                      FROM premises p JOIN locations l ON l.id = p.location_id ORDER BY l.name, p.code')->fetchAll();
$PREM_STATUS = ['vacant' => 'Kosong', 'rented' => 'Disewa', 'maintenance' => 'Penyelenggaraan', 'inactive' => 'Tidak Aktif'];

function s_err($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback d-block" data-server-error>' . e($errors[$k]) . '</div>' : ''; }
function s_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
/** Mesej lalai disembunyikan jika pelayan sudah memberi ralat untuk medan ini (satu mesej sahaja). */
function s_fb($errors, $k, $default) { return '<div class="invalid-feedback' . (isset($errors[$k]) ? ' d-none' : '') . '">' . e($default) . '</div>' . s_err($errors, $k); }
/** Ralat untuk borang tertentu sahaja (Sewaan Baharu atau Kemaskini). */
$eNew = $openModal === 'create' ? $errors : [];
$eUpd = $openModal === 'update' ? $errors : [];
$d = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '—';
$editRow = $old ? db_row('SELECT r.agreement_no, r.account_no, o.full_name, p.code AS premise_code, p.lot_no, l.name AS location_name ' . $base . ' WHERE r.id = ?', [(int)$old['id']]) : null;
$nf = $new ?? ['owner_id' => 0, 'premise_id' => 0, 'agreement_no' => sewaan_next_agreement(), 'account_no' => sewaan_next_account(),
               'business_name' => '', 'start_date' => '', 'end_date' => '', 'monthly_rent' => '', 'deposit' => '', 'status' => 'pending'];
$tabUrl = fn($k) => 'sewaan.php' . (($q = http_build_query(array_filter(['tab' => $k === 'semua' ? null : $k] + $filters))) ? "?$q" : '');
?>

<?php page_header('Pengurusan Sewaan', 'Perjanjian sewaan premis, pembaharuan dan permohonan baharu.',
    '<button class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalSewaanBaharu"><i class="bi bi-plus-lg"></i> Sewaan Baharu</button>'); ?>

<?= flash() ?>

<div class="card-mbas">
    <div class="nav-tabs-mbas">
        <?php foreach (SEWAAN_TABS as $k => [$label]): ?>
            <a href="<?= e($tabUrl($k)) ?>"<?= $tab === $k ? ' class="active" aria-current="page"' : '' ?> data-tab="<?= $k ?>"><?= e($label) ?>
                <?php if ($k === 'hampir'): ?><span class="nav-pill" style="background:var(--mbas-yellow);color:#5c4500"><?= (int)$tabCounts[$k] ?></span>
                <?php else: ?><span class="chip ms-1 py-0 px-2"><?= number_format((int)$tabCounts[$k]) ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </div>
    <form class="filter-bar" method="get" action="sewaan.php" data-server-filter>
        <?php if ($tab !== 'semua'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari no. perjanjian, pemilik atau premis..."></div>
        <select class="form-select" name="lokasi" aria-label="Lokasi">
            <option value="">Semua Lokasi</option>
            <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $filters['lokasi'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button>
        <?php if (array_filter($filters)): ?><a href="<?= e('sewaan.php' . ($tab !== 'semua' ? '?tab=' . $tab : '')) ?>" class="btn btn-link btn-sm">Set semula</a><?php endif; ?>
    </form>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Perjanjian</th><th>Perniagaan / Pemilik</th><th>Premis</th><th>Tempoh</th><th class="text-end">Sewa</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr class="table-empty"><td colspan="7"><i class="bi bi-inbox me-1"></i> <?= ($filters['q'] !== '' || $filters['lokasi']) ? 'Tiada rekod sepadan dengan carian atau penapis.' : 'Tiada rekod sewaan.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $label = sewaan_label($r);
                $data = [
                    'id' => (int)$r['id'], 'agreement_no' => $r['agreement_no'], 'account_no' => $r['account_no'],
                    'business_name' => $r['business_name'], 'owner' => $r['full_name'], 'ic_no' => $r['ic_no'],
                    'phone' => $r['phone'], 'email' => $r['email'],
                    'premise' => $r['premise_code'] . ' · ' . $r['lot_no'], 'location' => $r['location_name'],
                    'start_date' => $r['start_date'], 'end_date' => $r['end_date'],
                    'period' => $d($r['start_date']) . ' – ' . $d($r['end_date']),
                    'monthly_rent' => $r['monthly_rent'], 'rent_label' => rm($r['monthly_rent']),
                    'deposit' => $r['deposit'], 'deposit_label' => rm($r['deposit']),
                    'status' => $r['status'], 'status_label' => t($label),
                    'n_bills' => (int)$r['n_bills'], 'n_payments' => (int)$r['n_payments'], 'n_notices' => (int)$r['n_notices'],
                    'updated' => date('d/m/Y H:i', strtotime($r['updated_at'])),
                ]; ?>
                <tr>
                    <td class="mono"><?= e($r['agreement_no']) ?></td>
                    <td><div class="cell-main"><?= e($r['business_name']) ?></div><div class="cell-sub"><?= e($r['full_name']) ?></div></td>
                    <td><?= e($r['lot_no'] . ', ' . $r['location_name']) ?></td>
                    <td class="small"><?= $d($r['start_date']) ?><br><span class="text-muted">hingga <?= $d($r['end_date']) ?></span></td>
                    <td class="text-end fw-bold"><?= rm($r['monthly_rent']) ?></td>
                    <td><?= status_badge($label) ?></td>
                    <td>
                        <div class="row-actions" data-sewaan="<?= e(json_encode($data, JSON_UNESCAPED_UNICODE)) ?>">
                            <button type="button" class="btn-icon" title="Lihat" data-sewaan-view><i class="bi bi-eye"></i></button>
                            <button type="button" class="btn-icon" title="Kemaskini" data-sewaan-edit><i class="bi bi-pencil"></i></button>
                            <form method="post" action="<?= e($back) ?>" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <button type="button" class="btn-icon danger" title="Padam" data-sewaan-delete><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, SEWAAN_PER_PAGE) ?>
</div>

<!-- Modal Sewaan Baharu -->
<div class="modal fade" id="modalSewaanBaharu" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="sewaan.php" novalidate id="sewaanBaharuForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Daftar Perjanjian Sewaan Baharu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="n_owner">Pemilik <span class="req">*</span></label>
                        <select class="form-select<?= s_inv($eNew, 'owner_id') ?>" id="n_owner" name="owner_id" required>
                            <option value="">— Pilih pemilik —</option>
                            <?php foreach ($owners as $o): ?><option value="<?= (int)$o['id'] ?>"<?= (int)$nf['owner_id'] === (int)$o['id'] ? ' selected' : '' ?>><?= e($o['full_name']) ?> (<?= e($o['ic_no']) ?>)</option><?php endforeach; ?>
                        </select><?= s_fb($eNew, 'owner_id', 'Sila pilih pemilik.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_premise">Premis <span class="req">*</span></label>
                        <select class="form-select<?= s_inv($eNew, 'premise_id') ?>" id="n_premise" name="premise_id" required>
                            <option value="">— Pilih premis —</option>
                            <?php foreach ($premList as $pr): $blocked = in_array($pr['status'], ['maintenance', 'inactive'], true); ?>
                                <option value="<?= (int)$pr['id'] ?>" data-rent="<?= e($pr['monthly_rent']) ?>" data-busy="<?= e($pr['busy'] ?? '') ?>"<?= $blocked ? ' disabled' : '' ?><?= (int)$nf['premise_id'] === (int)$pr['id'] ? ' selected' : '' ?>><?= e($pr['code'] . ' · ' . $pr['lot_no'] . ', ' . $pr['location_name']) ?> — <?= e($PREM_STATUS[$pr['status']] ?? $pr['status']) ?></option>
                            <?php endforeach; ?>
                        </select><?= s_fb($eNew, 'premise_id', 'Sila pilih premis.') ?>
                        <div class="form-text" id="n_busy"></div></div>
                    <div class="col-md-6"><label class="form-label" for="n_agree">No. Perjanjian <span class="req">*</span></label><input class="form-control mono<?= s_inv($eNew, 'agreement_no') ?>" id="n_agree" name="agreement_no" value="<?= e($nf['agreement_no']) ?>" required pattern="SW-[0-9]{4}-[0-9]{4}" maxlength="12"><?= s_fb($eNew, 'agreement_no', 'No. perjanjian mesti dalam format SW-0000-0000.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_acc">No. Akaun Sewaan <span class="req">*</span></label><input class="form-control mono<?= s_inv($eNew, 'account_no') ?>" id="n_acc" name="account_no" value="<?= e($nf['account_no']) ?>" required pattern="AK-[0-9]{6}" maxlength="9"><?= s_fb($eNew, 'account_no', 'No. akaun sewaan mesti dalam format AK-000000.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_biz">Nama Perniagaan <span class="req">*</span></label><input class="form-control<?= s_inv($eNew, 'business_name') ?>" id="n_biz" name="business_name" value="<?= e($nf['business_name']) ?>" required maxlength="150" placeholder="cth: Kedai Runcit Pak Mat"><?= s_fb($eNew, 'business_name', 'Sila masukkan nama perniagaan.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_status">Status <span class="req">*</span></label><select class="form-select<?= s_inv($eNew, 'status') ?>" id="n_status" name="status" required><?php foreach (SEWAAN_NEW_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $nf['status'] === $k ? ' selected' : '' ?>><?= e($v === 'Menunggu' ? 'Menunggu (Permohonan Baharu)' : $v) ?></option><?php endforeach; ?></select><?= s_fb($eNew, 'status', 'Sila pilih status.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_start">Tarikh Mula <span class="req">*</span></label><input type="date" class="form-control<?= s_inv($eNew, 'start_date') ?>" id="n_start" name="start_date" value="<?= e($nf['start_date']) ?>" required><?= s_fb($eNew, 'start_date', 'Sila masukkan tarikh mula yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_end">Tarikh Tamat <span class="req">*</span></label><input type="date" class="form-control<?= s_inv($eNew, 'end_date') ?>" id="n_end" name="end_date" value="<?= e($nf['end_date']) ?>" required><?= s_fb($eNew, 'end_date', 'Sila masukkan tarikh tamat yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_rent">Sewa Bulanan (RM) <span class="req">*</span></label><input type="number" class="form-control<?= s_inv($eNew, 'monthly_rent') ?>" id="n_rent" name="monthly_rent" value="<?= e($nf['monthly_rent']) ?>" min="0.01" step="0.01" required><?= s_fb($eNew, 'monthly_rent', 'Sila masukkan kadar sewa yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="n_dep">Deposit (RM) <span class="req">*</span></label><input type="number" class="form-control<?= s_inv($eNew, 'deposit') ?>" id="n_dep" name="deposit" value="<?= e($nf['deposit']) ?>" min="0" step="0.01" required><?= s_fb($eNew, 'deposit', 'Sila masukkan deposit yang sah.') ?></div>
                    <div class="col-12"><div class="form-text">Premis yang sudah mempunyai sewaan aktif atau permohonan dalam tempoh yang bertindih tidak boleh didaftarkan. Status premis dikemas kini secara automatik apabila sewaan Aktif didaftarkan.</div></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal" data-cancel>Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal butiran perjanjian sewaan -->
<div class="modal fade" id="modalSewaanView" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Butiran Perjanjian Sewaan <span class="mono text-mbas ms-1" data-v="agreement_no"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="info-grid">
                    <div><dt>No. Perjanjian</dt><dd class="mono" data-v="agreement_no"></dd></div>
                    <div><dt>No. Akaun Sewaan</dt><dd class="mono" data-v="account_no"></dd></div>
                    <div><dt>Nama Perniagaan</dt><dd data-v="business_name"></dd></div>
                    <div><dt>Status</dt><dd data-v="status_label"></dd></div>
                    <div><dt>Pemilik</dt><dd data-v="owner"></dd></div>
                    <div><dt>No. Kad Pengenalan</dt><dd class="mono" data-v="ic_no"></dd></div>
                    <div><dt>No. Telefon</dt><dd data-v="phone"></dd></div>
                    <div><dt>E-mel</dt><dd data-v="email"></dd></div>
                    <div><dt>Premis</dt><dd data-v="premise"></dd></div>
                    <div><dt>Lokasi</dt><dd data-v="location"></dd></div>
                    <div><dt>Tempoh Sewaan</dt><dd data-v="period"></dd></div>
                    <div><dt>Sewa Bulanan</dt><dd class="fw-bold" data-v="rent_label"></dd></div>
                    <div><dt>Deposit</dt><dd data-v="deposit_label"></dd></div>
                    <div><dt>Dikemaskini</dt><dd data-v="updated"></dd></div>
                    <div><dt>Bil</dt><dd data-v="n_bills"></dd></div>
                    <div><dt>Bayaran</dt><dd data-v="n_payments"></dd></div>
                </dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-mbas" id="sewaanViewEdit"><i class="bi bi-pencil"></i> Kemaskini</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal kemaskini sewaan -->
<div class="modal fade" id="modalSewaan" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" method="post" action="<?= e($back) ?>" novalidate id="sewaanForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?= (int)($old['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Kemaskini Sewaan <span class="mono text-mbas ms-1" data-f="agreement_no"><?= e($editRow['agreement_no'] ?? '') ?></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">No. Akaun Sewaan</label><input class="form-control mono" data-f="account_no" value="<?= e($editRow['account_no'] ?? '') ?>" readonly disabled></div>
                    <div class="col-md-6"><label class="form-label">Pemilik</label><input class="form-control" data-f="owner" value="<?= e($editRow['full_name'] ?? '') ?>" readonly disabled></div>
                    <div class="col-12"><label class="form-label">Premis</label><input class="form-control" data-f="premise_full" value="<?= $editRow ? e($editRow['premise_code'] . ' · ' . $editRow['lot_no'] . ', ' . $editRow['location_name']) : '' ?>" readonly disabled></div>
                    <div class="col-md-6"><label class="form-label" for="s_biz">Nama Perniagaan <span class="req">*</span></label><input class="form-control<?= s_inv($eUpd, 'business_name') ?>" id="s_biz" name="business_name" value="<?= e($old['business_name'] ?? '') ?>" required maxlength="150"><?= s_fb($eUpd, 'business_name', 'Sila masukkan nama perniagaan.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="s_status">Status <span class="req">*</span></label><select class="form-select<?= s_inv($eUpd, 'status') ?>" id="s_status" name="status" required><?php foreach (SEWAAN_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= ($old['status'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><?= s_fb($eUpd, 'status', 'Sila pilih status yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="s_start">Tarikh Mula <span class="req">*</span></label><input type="date" class="form-control<?= s_inv($eUpd, 'start_date') ?>" id="s_start" name="start_date" value="<?= e($old['start_date'] ?? '') ?>" required><?= s_fb($eUpd, 'start_date', 'Sila masukkan tarikh mula yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="s_end">Tarikh Tamat <span class="req">*</span></label><input type="date" class="form-control<?= s_inv($eUpd, 'end_date') ?>" id="s_end" name="end_date" value="<?= e($old['end_date'] ?? '') ?>" required><?= s_fb($eUpd, 'end_date', 'Sila masukkan tarikh tamat yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="s_rent">Sewa Bulanan (RM) <span class="req">*</span></label><input type="number" class="form-control<?= s_inv($eUpd, 'monthly_rent') ?>" id="s_rent" name="monthly_rent" value="<?= e($old['monthly_rent'] ?? '') ?>" min="0.01" step="0.01" required><?= s_fb($eUpd, 'monthly_rent', 'Sila masukkan kadar sewa yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="s_dep">Deposit (RM) <span class="req">*</span></label><input type="number" class="form-control<?= s_inv($eUpd, 'deposit') ?>" id="s_dep" name="deposit" value="<?= e($old['deposit'] ?? '') ?>" min="0" step="0.01" required><?= s_fb($eUpd, 'deposit', 'Sila masukkan deposit yang sah.') ?></div>
                    <div class="col-12"><div class="form-text">No. perjanjian, no. akaun, premis dan pemilik tidak boleh diubah di sini. Status premis dikemas kini secara automatik mengikut status sewaan.</div></div>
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
    var form = document.getElementById('sewaanForm'), modalEl = document.getElementById('modalSewaan');
    var nform = document.getElementById('sewaanBaharuForm'), nmodalEl = document.getElementById('modalSewaanBaharu');
    var viewEl = document.getElementById('modalSewaanView'), current = null, EMPTY = '—';
    function data(btn) { return JSON.parse(btn.closest('[data-sewaan]').getAttribute('data-sewaan')); }
    function clearServerError(ev) {
        var box = ev.target.closest('[class*=col-]'), s = box && box.querySelector('[data-server-error]');
        if (!s) return;
        s.remove(); ev.target.classList.remove('is-invalid');
        var d = box.querySelector('.invalid-feedback.d-none'); if (d) d.classList.remove('d-none');
    }
    [form, nform].forEach(function (f) { f.addEventListener('input', clearServerError); f.addEventListener('change', clearServerError); });

    // Sewaan Baharu: maklumat premis terpilih (sewaan sedia ada) & cadangan kadar sewa / deposit
    var nPrem = nform.elements.premise_id, nBusy = document.getElementById('n_busy');
    function premInfo(fillRent) {
        var o = nPrem.options[nPrem.selectedIndex];
        var busy = o ? o.getAttribute('data-busy') : null;
        nBusy.textContent = busy ? 'Sewaan sedia ada: {list}'.replace('{list}', busy) : String();
        nBusy.className = busy ? 'form-text text-warning' : 'form-text';
        if (fillRent && o && o.getAttribute('data-rent')) {
            var rent = parseFloat(o.getAttribute('data-rent'));
            nform.elements.monthly_rent.value = rent.toFixed(2);
            if (!nform.elements.deposit.value) nform.elements.deposit.value = (rent * 3).toFixed(2);
        }
    }
    nPrem.addEventListener('change', function () { premInfo(true); });
    premInfo(false);

    function fill(r) {
        form.reset(); form.classList.remove('was-validated');
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('[data-server-error]').forEach(function (el) { el.remove(); });
        form.querySelectorAll('.invalid-feedback.d-none').forEach(function (el) { el.classList.remove('d-none'); });
        form.elements.id.value = r.id;
        form.querySelector('[data-f=agreement_no]').textContent = r.agreement_no;
        form.querySelector('[data-f=account_no]').value = r.account_no;
        form.querySelector('[data-f=owner]').value = r.owner;
        form.querySelector('[data-f=premise_full]').value = r.premise + ', ' + r.location;
        form.elements.business_name.value = r.business_name;
        form.elements.status.value = r.status;
        form.elements.start_date.value = r.start_date;
        form.elements.end_date.value = r.end_date;
        form.elements.monthly_rent.value = r.monthly_rent;
        form.elements.deposit.value = r.deposit;
    }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-sewaan-view], [data-sewaan-edit], [data-sewaan-delete]');
        if (!b) return;
        var r = data(b);
        if (b.hasAttribute('data-sewaan-view')) {
            current = r;
            viewEl.querySelectorAll('[data-v]').forEach(function (el) { var v = r[el.getAttribute('data-v')]; el.textContent = (v === null || v === undefined || v === String()) ? EMPTY : v; });
            bootstrap.Modal.getOrCreateInstance(viewEl).show();
        } else if (b.hasAttribute('data-sewaan-edit')) {
            fill(r); bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            if (r.n_bills + r.n_payments + r.n_notices > 0) {
                mbasToast('Sewaan {no} mempunyai rekod bil, bayaran atau notis dan tidak boleh dipadam. Tukar status kepada Ditamatkan sebagai ganti.'.replace('{no}', r.agreement_no), false);
                return;
            }
            var f = b.closest('form');
            mbasConfirm({ title: 'Padam Sewaan', text: 'Padam sewaan {no} ({biz})? Tindakan ini tidak boleh dibatalkan.'.replace('{no}', r.agreement_no).replace('{biz}', r.business_name) }, function () { f.submit(); });
        }
    });
    document.getElementById('sewaanViewEdit').addEventListener('click', function () {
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
