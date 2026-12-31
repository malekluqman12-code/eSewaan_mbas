<?php
/**
 * Pengurusan Lot Rumah Kedai — Admin MBAS (modul `sewaan`).
 *  - Senarai lot Rumah Kedai (lokasi is_rumah_kedai = 1 & aktif), carian, penapis status, jumlah ikut status.
 *  - Tambah Lot / Edit Lot (?tambah=1 | ?edit=ID) — POST aksi=simpan (CSRF).
 *  - Tandakan Tidak Tersedia (premises.status = inactive) / Aktifkan Semula (premises.status = vacant) — POST aksi=status (CSRF).
 *  - Status paparan dikira oleh rk_sql_status() (sama seperti Cari Lot): Kosong / Dalam Proses Permohonan / Tidak Tersedia.
 *  - Tiada fungsi padam. Lot yang ada permohonan aktif atau Lulus tidak boleh ditukar lokasi / no. lot.
 *  - Semua perubahan dibuat di bawah kunci yang sama dengan Permohonan Baharu (esewaan_permohonan_baharu)
 *    supaya semakan permohonan aktif tidak bertembung dengan permohonan yang sedang dihantar.
 *  - Struktur database sedia ada (premises, locations) digunakan; tiada migrasi.
 */
$PAGE = 'lot'; $TITLE = 'Pengurusan Lot Rumah Kedai'; $ALLOW = ['admin']; $PERM = 'sewaan';
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW, 'sewaan');
require_once __DIR__ . '/includes/rumah_kedai.php';

$siap = rk_ready();
const LOT_KUNCI = 'esewaan_permohonan_baharu';
$len = fn($s) => mb_strlen($s);

/** Lokasi Rumah Kedai aktif (untuk pilihan borang & penapis). */
$lokasi = $siap ? db_run("SELECT id, code, name, total_units FROM locations WHERE is_rumah_kedai = 1 AND status = 'active' ORDER BY code")->fetchAll() : [];
$lokasiIds = array_map(fn($l) => (int)$l['id'], $lokasi);

/** Bilangan permohonan aktif (dalam proses) dan Lulus bagi satu lot. */
function lot_permohonan_kiraan($id)
{
    $in = "'" . implode("','", PERMOHONAN_DALAM_PROSES) . "'";
    if (!permohonan_ready()) return ['aktif' => 0, 'lulus' => 0, 'semua' => 0];
    return db_row("SELECT COALESCE(SUM(status IN ($in)), 0) AS aktif, COALESCE(SUM(status = 'approved'), 0) AS lulus, COUNT(*) AS semua
                     FROM applications WHERE premise_id = ?", [(int)$id]);
}

/** Satu lot Rumah Kedai untuk Admin (null jika bukan lot Rumah Kedai). */
function lot_admin($id)
{
    return db_row('SELECT p.id, p.code, p.lot_no, p.location_id, p.size_desc, p.monthly_rent, p.status AS premise_status, p.notes,
                          l.name AS location, (' . rk_sql_status() . ') AS lot_status
                   ' . rk_lot_from() . ' AND p.id = ?', [(int)$id]);
}

/** URL senarai dengan penapis semasa dikekalkan. */
function lot_url(array $f, array $extra = [])
{
    $q = array_filter(['q' => $f['q'], 'lokasi' => $f['lokasi'] ?: '', 'status' => $f['status']] + $extra, fn($v) => $v !== '' && $v !== null);
    return 'lot.php' . ($q ? '?' . http_build_query($q) : '');
}

$f = [
    'q'      => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
    'lokasi' => in_array((int)($_GET['lokasi'] ?? 0), $lokasiIds, true) ? (int)$_GET['lokasi'] : 0,
    'status' => isset(LOT_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '',
];

/* ---------------------------------------------------------------- POST */
$errors = []; $form = null; $mod = null; $editLot = null; $kiraan = null;
if ($siap && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $me = current_user();
    $aksi = (string)($_POST['aksi'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $back = (string)($_POST['kembali'] ?? '');
    $back = preg_match('~^lot\.php(\?[A-Za-z0-9_=&%.\-+]*)?$~', $back) ? $back : 'lot.php';

    if ($aksi === 'status') {
        // Tandakan Tidak Tersedia / Aktifkan Semula
        $ke = (string)($_POST['ke'] ?? '');
        $pdo = db(); $locked = false;
        try {
            if (!in_array($ke, ['inactive', 'vacant'], true)) throw new DomainException('Tindakan tidak sah.');
            $locked = (int)db_value('SELECT GET_LOCK(?, 10)', [LOT_KUNCI]) === 1;
            if (!$locked) throw new DomainException('Sistem sibuk. Sila cuba lagi.');
            $pdo->beginTransaction();
            $lot = lot_admin($id);
            if (!$lot) throw new DomainException('Lot tidak dijumpai.');
            db_value('SELECT id FROM premises WHERE id = ? FOR UPDATE', [$id]);
            if ($ke === 'inactive') {
                if ($lot['premise_status'] === 'inactive') throw new DomainException('Lot ini sudah ditandakan Tidak Tersedia.');
                if ((int)lot_permohonan_kiraan($id)['aktif'] > 0) {
                    throw new DomainException('Lot ini mempunyai permohonan yang masih diproses. Selesaikan permohonan tersebut dahulu sebelum menandakan lot Tidak Tersedia.');
                }
            } elseif ($lot['premise_status'] === 'vacant') {
                throw new DomainException('Lot ini sudah aktif.');
            }
            db_run('UPDATE premises SET status = ? WHERE id = ?', [$ke, $id]);
            audit_log('lot.status', 'premises', $id, ['status' => $lot['premise_status']], ['status' => $ke, 'lot_no' => $lot['lot_no']]);
            $pdo->commit();
            $baru = lot_admin($id);
            $msg = $ke === 'inactive' ? 'Lot %s telah ditandakan Tidak Tersedia.' : 'Lot %s telah diaktifkan semula.';
            set_flash(sprintf(e(t($msg)), '<b>' . e($lot['lot_no']) . '</b>')
                . ($ke === 'vacant' && $baru && $baru['lot_status'] !== 'kosong'
                    ? ' ' . e(t('Status lot masih Tidak Tersedia kerana terdapat permohonan Lulus atau sewaan aktif bagi lot ini.')) : ''));
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (!$ex instanceof DomainException) error_log('lot status: ' . $ex->getMessage());
            set_flash(e(t($ex instanceof DomainException ? $ex->getMessage() : 'Perubahan tidak dapat disimpan. Sila cuba lagi.')), false);
        } finally {
            if ($locked) db_value('SELECT RELEASE_LOCK(?)', [LOT_KUNCI]);
        }
        header('Location: ' . $back); exit;
    }

    if ($aksi === 'simpan') {
        $form = [
            'location_id'  => (int)($_POST['location_id'] ?? 0),
            'lot_no'       => trim(preg_replace('/\s+/u', ' ', (string)($_POST['lot_no'] ?? ''))),
            'size_desc'    => trim((string)($_POST['size_desc'] ?? '')),
            'monthly_rent' => trim(str_replace(',', '', (string)($_POST['monthly_rent'] ?? ''))),
            'notes'        => trim((string)($_POST['notes'] ?? '')),
        ];
        $mod = $id > 0 ? 'edit' : 'tambah';
        if ($mod === 'edit') {
            $editLot = lot_admin($id);
            if (!$editLot) { set_flash(e(t('Lot tidak dijumpai.')), false); header('Location: ' . $back); exit; }
            $kiraan = lot_permohonan_kiraan($id);
        }
        $kunciMedan = $mod === 'edit' && ((int)$kiraan['aktif'] + (int)$kiraan['lulus']) > 0;
        if ($kunciMedan) { $form['location_id'] = (int)$editLot['location_id']; $form['lot_no'] = $editLot['lot_no']; }

        if (!in_array($form['location_id'], $lokasiIds, true)) $errors['location_id'] = 'Sila pilih lokasi Rumah Kedai.';
        if ($form['lot_no'] === '') $errors['lot_no'] = 'Sila masukkan no. lot.';
        elseif ($len($form['lot_no']) > 30) $errors['lot_no'] = 'No. lot terlalu panjang (maksimum 30 aksara).';
        elseif (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .\/\-]*$/u', $form['lot_no'])) $errors['lot_no'] = 'No. lot hanya boleh mengandungi huruf, nombor, ruang, titik, sengkang dan garis condong.';
        if ($len($form['size_desc']) > 50) $errors['size_desc'] = 'Keluasan terlalu panjang (maksimum 50 aksara).';
        if ($form['monthly_rent'] === '') $form['monthly_rent'] = '0';
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $form['monthly_rent'])) $errors['monthly_rent'] = 'Kadar sewa tidak sah. Masukkan nombor (cth. 850 atau 850.00). Masukkan 0 jika kadar ditetapkan oleh MBAS.';
        if ($len($form['notes']) > 255) $errors['notes'] = 'Catatan terlalu panjang (maksimum 255 aksara).';

        if (!$errors) {
            $pdo = db(); $locked = false;
            try {
                $locked = (int)db_value('SELECT GET_LOCK(?, 10)', [LOT_KUNCI]) === 1;
                if (!$locked) throw new DomainException('Sistem sibuk. Sila cuba lagi.');
                $pdo->beginTransaction();
                if (db_value('SELECT COUNT(*) FROM premises WHERE location_id = ? AND lot_no = ? AND id <> ?', [$form['location_id'], $form['lot_no'], $id])) {
                    throw new DomainException('dup');
                }
                $nilai = [$form['location_id'], $form['lot_no'], $form['size_desc'] !== '' ? $form['size_desc'] : null,
                          number_format((float)$form['monthly_rent'], 2, '.', ''), $form['notes'] !== '' ? $form['notes'] : null];
                if ($mod === 'tambah') {
                    // Kod dalaman unik dijana oleh sistem (bukan no. lot rasmi): RKL-<id>
                    db_run("INSERT INTO premises (code, location_id, lot_no, category, size_desc, monthly_rent, status, notes)
                            VALUES (?, ?, ?, 'kedai', ?, ?, 'vacant', ?)", array_merge(['TMP-' . bin2hex(random_bytes(6))], $nilai));
                    $id = (int)$pdo->lastInsertId();
                    db_run("UPDATE premises SET code = ? WHERE id = ?", [sprintf('RKL-%05d', $id), $id]);
                    audit_log('lot.create', 'premises', $id, null, ['location_id' => $form['location_id'], 'lot_no' => $form['lot_no']]);
                } else {
                    db_value('SELECT id FROM premises WHERE id = ? FOR UPDATE', [$id]);
                    // Semak semula di bawah kunci: permohonan mungkin baru sahaja dihantar
                    $k = lot_permohonan_kiraan($id);
                    $tukar = $form['location_id'] !== (int)$editLot['location_id'] || $form['lot_no'] !== $editLot['lot_no'];
                    if ($tukar && ((int)$k['aktif'] + (int)$k['lulus']) > 0) throw new DomainException('kunci');
                    $lama = [(int)$editLot['location_id'], $editLot['lot_no'], $editLot['size_desc'], number_format((float)$editLot['monthly_rent'], 2, '.', ''), $editLot['notes']];
                    if ($nilai === $lama) {   // tiada perubahan: tiada UPDATE / audit log
                        $pdo->rollBack();
                        set_flash(sprintf(e(t('Tiada perubahan dibuat pada lot %s.')), '<b>' . e($form['lot_no']) . '</b>'));
                        db_value('SELECT RELEASE_LOCK(?)', [LOT_KUNCI]);
                        header('Location: ' . $back); exit;
                    }
                    db_run('UPDATE premises SET location_id = ?, lot_no = ?, size_desc = ?, monthly_rent = ?, notes = ? WHERE id = ?', array_merge($nilai, [$id]));
                    audit_log('lot.update', 'premises', $id,
                        ['location_id' => (int)$editLot['location_id'], 'lot_no' => $editLot['lot_no'], 'size_desc' => $editLot['size_desc'],
                         'monthly_rent' => $editLot['monthly_rent'], 'notes' => $editLot['notes']],
                        ['location_id' => $form['location_id'], 'lot_no' => $form['lot_no'], 'size_desc' => $nilai[2], 'monthly_rent' => $nilai[3], 'notes' => $nilai[4]]);
                }
                $pdo->commit();
                db_value('SELECT RELEASE_LOCK(?)', [LOT_KUNCI]); $locked = false;
                set_flash(sprintf(e(t($mod === 'tambah' ? 'Lot %s berjaya ditambah.' : 'Maklumat lot %s berjaya dikemas kini.')), '<b>' . e($form['lot_no']) . '</b>'));
                header('Location: ' . $back); exit;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $kod = $ex instanceof DomainException ? $ex->getMessage() : (($ex instanceof PDOException && ($ex->errorInfo[1] ?? 0) === 1062) ? 'dup' : '');
                if ($kod === 'dup') $errors['lot_no'] = 'No. lot ini sudah wujud di lokasi tersebut.';
                elseif ($kod === 'kunci') $errors['_'] = 'Lot ini baru sahaja menerima permohonan. Lokasi dan no. lot tidak boleh ditukar.';
                elseif ($ex instanceof DomainException) $errors['_'] = $kod;
                else { error_log('lot simpan: ' . $ex->getMessage()); $errors['_'] = 'Perubahan tidak dapat disimpan. Sila cuba lagi.'; }
            } finally {
                if ($locked) db_value('SELECT RELEASE_LOCK(?)', [LOT_KUNCI]);
            }
        }
    } elseif ($aksi !== 'simpan') {
        header('Location: lot.php'); exit;
    }
}

/* ---------------------------------------------------------------- GET: borang */
if ($siap && $mod === null) {
    if (isset($_GET['tambah'])) {
        $mod = 'tambah';
        $form = ['location_id' => $f['lokasi'], 'lot_no' => '', 'size_desc' => '', 'monthly_rent' => '', 'notes' => ''];
    } elseif (isset($_GET['edit'])) {
        $editLot = lot_admin((int)$_GET['edit']);
        if (!$editLot) { set_flash(e(t('Lot tidak dijumpai.')), false); header('Location: lot.php'); exit; }
        $mod = 'edit';
        $kiraan = lot_permohonan_kiraan($editLot['id']);
        $form = ['location_id' => (int)$editLot['location_id'], 'lot_no' => $editLot['lot_no'], 'size_desc' => (string)$editLot['size_desc'],
                 'monthly_rent' => (float)$editLot['monthly_rent'] > 0 ? number_format((float)$editLot['monthly_rent'], 2, '.', '') : '0',
                 'notes' => (string)$editLot['notes']];
    }
}

/* ---------------------------------------------------------------- GET: senarai */
$perPage = 15;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = 0; $lots = []; $jumlah = ['kosong' => 0, 'proses' => 0, 'tidak_tersedia' => 0]; $semua = 0;
if ($siap && $mod === null) {
    $st = rk_sql_status();
    foreach (db_run("SELECT ($st) AS s, COUNT(*) AS n " . rk_lot_from() . ' GROUP BY s')->fetchAll() as $r) $jumlah[$r['s']] = (int)$r['n'];
    $semua = array_sum($jumlah);

    $where = ''; $args = [];
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $where .= ' AND (l.name LIKE ? OR p.lot_no LIKE ? OR p.code LIKE ?)'; array_push($args, $like, $like, $like);
    }
    if ($f['lokasi']) { $where .= ' AND l.id = ?'; $args[] = $f['lokasi']; }
    if ($f['status'] !== '') { $where .= " AND ($st) = ?"; $args[] = $f['status']; }
    $total = (int)db_value('SELECT COUNT(*) ' . rk_lot_from() . $where, $args);
    $page = min($page, max(1, (int)ceil($total / $perPage)));
    $in = "'" . implode("','", PERMOHONAN_DALAM_PROSES) . "'";
    $appCols = permohonan_ready()
        ? ", (SELECT COUNT(*) FROM applications a WHERE a.premise_id = p.id AND a.status IN ($in)) AS app_aktif,
             (SELECT COUNT(*) FROM applications a WHERE a.premise_id = p.id AND a.status = 'approved') AS app_lulus"
        : ', 0 AS app_aktif, 0 AS app_lulus';
    $lots = db_run("SELECT p.id, p.code, p.lot_no, p.size_desc, p.monthly_rent, p.status AS premise_status, p.notes,
                           l.name AS location, ($st) AS lot_status $appCols
                    " . rk_lot_from() . $where . '
                    ORDER BY l.code, p.lot_no LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $args)->fetchAll();
}

$CRUMB = $mod === 'tambah' ? 'Tambah Lot' : ($mod === 'edit' ? 'Edit Lot' : 'Pengurusan Lot Rumah Kedai');
require __DIR__ . '/includes/header.php';
$kembali = lot_url($f, ['page' => $page > 1 ? $page : null]);

if (!$siap): ?>
<?php page_header('Pengurusan Lot Rumah Kedai'); ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Maklumat lokasi Rumah Kedai belum tersedia.')) ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; return; endif;

/* ================================================================ BORANG TAMBAH / EDIT */
if ($mod !== null):
    $kunciMedan = $mod === 'edit' && ((int)$kiraan['aktif'] + (int)$kiraan['lulus']) > 0;
    $inv = fn($k) => isset($errors[$k]) ? ' is-invalid' : '';
    $err = fn($k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e(t($errors[$k])) . '</div>' : '';
    page_header($mod === 'tambah' ? 'Tambah Lot' : 'Edit Lot',
        t($mod === 'tambah' ? 'Tambah lot Rumah Kedai baharu berdasarkan maklumat rasmi MBAS.' : 'Kemas kini maklumat lot Rumah Kedai.'),
        '<a href="' . e($kembali) . '" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-left"></i> ' . e(t('Kembali ke Senarai Lot')) . '</a>'); ?>

<?php if (!empty($errors['_'])): ?><div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t($errors['_'])) ?></div></div><?php endif; ?>
<?php if (!$lokasi): ?><div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Tiada lokasi Rumah Kedai yang aktif.')) ?></div></div><?php endif; ?>

<div class="card-mbas" style="max-width:820px">
    <div class="card-head"><div><h2><i class="bi <?= $mod === 'tambah' ? 'bi-plus-square' : 'bi-pencil-square' ?>"></i> <?= e(t('Maklumat Lot')) ?></h2>
        <?php if ($mod === 'edit'): ?><div class="sub"><span class="mono" data-no-i18n><?= e($editLot['code']) ?></span> · <?= rk_badge($editLot['lot_status']) ?></div><?php endif; ?></div></div>
    <form method="post" action="lot.php" class="card-body-mbas" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= $mod === 'edit' ? (int)$editLot['id'] : 0 ?>">
        <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
        <?php if ($kunciMedan): ?>
        <div class="alert-mbas warn mb-3"><i class="bi bi-lock-fill"></i><div><?= e(t('Lot ini mempunyai permohonan aktif atau telah Lulus. Lokasi dan no. lot tidak boleh ditukar.')) ?></div></div>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="location_id"><?= e(t('Lokasi Rumah Kedai')) ?> <span class="req">*</span></label>
                <select class="form-select<?= $inv('location_id') ?>" id="location_id" name="location_id" <?= $kunciMedan ? 'disabled' : 'required' ?>>
                    <option value=""><?= e(t('Pilih lokasi')) ?></option>
                    <?php foreach ($lokasi as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (int)$form['location_id'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
                </select>
                <?= $err('location_id') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="lot_no"><?= e(t('No. Lot')) ?> <span class="req">*</span></label>
                <input type="text" class="form-control<?= $inv('lot_no') ?>" id="lot_no" name="lot_no" maxlength="30" value="<?= e($form['lot_no']) ?>" <?= $kunciMedan ? 'readonly' : 'required' ?> placeholder="<?= e(t('Seperti dalam rekod rasmi MBAS')) ?>">
                <?= $err('lot_no') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="size_desc"><?= e(t('Keluasan')) ?></label>
                <input type="text" class="form-control<?= $inv('size_desc') ?>" id="size_desc" name="size_desc" maxlength="50" value="<?= e($form['size_desc']) ?>" placeholder="<?= e(t('cth. 20 x 70 kaki')) ?>">
                <?= $err('size_desc') ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="monthly_rent"><?= e(t('Kadar Sewa Bulanan')) ?> (RM)</label>
                <input type="text" inputmode="decimal" class="form-control<?= $inv('monthly_rent') ?>" id="monthly_rent" name="monthly_rent" maxlength="11" value="<?= e($form['monthly_rent']) ?>" placeholder="0.00">
                <div class="form-text"><?= e(t('Masukkan 0 jika kadar sewa ditetapkan oleh MBAS kemudian.')) ?></div>
                <?= $err('monthly_rent') ?>
            </div>
            <div class="col-12">
                <label class="form-label" for="notes"><?= e(t('Catatan')) ?></label>
                <textarea class="form-control<?= $inv('notes') ?>" id="notes" name="notes" rows="2" maxlength="255"><?= e($form['notes']) ?></textarea>
                <?= $err('notes') ?>
            </div>
        </div>
        <?php if ($mod === 'edit' && (int)$kiraan['semua'] > 0): ?>
        <p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> <?= e(sprintf(t('Lot ini mempunyai %d rekod permohonan. Lot tidak boleh dipadam.'), (int)$kiraan['semua'])) ?></p>
        <?php endif; ?>
        <div class="d-flex gap-2 justify-content-end mt-4">
            <a href="<?= e($kembali) ?>" class="btn btn-light-mbas"><?= e(t('Batal')) ?></a>
            <button type="submit" class="btn btn-mbas"<?= $lokasi ? '' : ' disabled' ?>><i class="bi bi-check2"></i> <?= e(t($mod === 'tambah' ? 'Tambah Lot' : 'Simpan Perubahan')) ?></button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; return; endif;

/* ================================================================ SENARAI */
page_header('Pengurusan Lot Rumah Kedai', t('Urus maklumat dan status lot Rumah Kedai MBAS.'),
    '<a href="' . e(lot_url($f, ['tambah' => 1])) . '" class="btn btn-mbas btn-sm"><i class="bi bi-plus-lg"></i> ' . e(t('Tambah Lot')) . '</a>'); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Lot', number_format($semua), 'bi-shop', t('Lot Rumah Kedai direkodkan')) ?>
    <?= stat_card('Kosong / Tersedia', number_format($jumlah['kosong']), 'bi-check-circle', t('Boleh dipohon'), 'green') ?>
    <?= stat_card('Dalam Proses Permohonan', number_format($jumlah['proses']), 'bi-hourglass-split', t('Permohonan sedang diproses'), 'yellow') ?>
    <?= stat_card('Tidak Tersedia', number_format($jumlah['tidak_tersedia']), 'bi-slash-circle', t('Lulus, disewa atau tidak aktif'), 'red') ?>
</div>

<div class="card-mbas">
    <div class="card-head"><div><h2><i class="bi bi-buildings"></i> <?= e(t('Senarai Lot')) ?></h2><div class="sub"><?= e(sprintf(t('%d lot'), $total)) ?></div></div></div>
    <form class="filter-bar" method="get" action="lot.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="<?= e(t('Cari lokasi atau no. lot...')) ?>" aria-label="<?= e(t('Carian')) ?>"></div>
        <select class="form-select" name="lokasi" aria-label="<?= e(t('Lokasi')) ?>">
            <option value=""><?= e(t('Semua Lokasi')) ?></option>
            <?php foreach ($lokasi as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $f['lokasi'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="form-select" name="status" aria-label="<?= e(t('Status')) ?>">
            <option value=""><?= e(t('Semua Status')) ?></option>
            <?php foreach (LOT_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e(current_lang() === 'en' ? LOT_STATUS_EN[$k] : $v) ?></option><?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> <?= e(t('Tapis')) ?></button>
        <?php if ($f['q'] !== '' || $f['lokasi'] || $f['status'] !== ''): ?><a href="lot.php" class="btn btn-link btn-sm"><?= e(t('Set semula')) ?></a><?php endif; ?>
    </form>
    <?php if (!$lots): ?>
        <div class="empty-state">
            <i class="bi bi-buildings"></i>
            <p class="mb-0"><?= e(t($semua ? 'Tiada lot sepadan dengan carian atau penapis.' : 'Belum ada lot Rumah Kedai direkodkan. Klik Tambah Lot untuk merekod lot berdasarkan maklumat rasmi MBAS.')) ?></p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas mb-0">
            <thead><tr>
                <th><?= e(t('No. Lot')) ?></th><th><?= e(t('Lokasi')) ?></th><th><?= e(t('Keluasan')) ?></th>
                <th><?= e(t('Kadar Sewa Bulanan')) ?></th><th><?= e(t('Status')) ?></th>
                <th class="text-end"><?= e(t('Tindakan')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($lots as $p):
                $tidakAktif = $p['premise_status'] !== 'vacant'; ?>
                <tr>
                    <td><span class="fw-semibold" data-no-i18n><?= e($p['lot_no']) ?></span>
                        <div class="cell-sub mono" data-no-i18n><?= e($p['code']) ?></div></td>
                    <td data-no-i18n><?= e($p['location']) ?></td>
                    <td data-no-i18n><?= $p['size_desc'] ? e($p['size_desc']) : '<span class="text-muted">—</span>' ?></td>
                    <td class="text-nowrap"><?= (float)$p['monthly_rent'] > 0 ? rm($p['monthly_rent']) : '<span class="text-muted">' . e(t('Ditetapkan oleh MBAS')) . '</span>' ?></td>
                    <td><?= rk_badge($p['lot_status']) ?>
                        <?php if ((int)$p['app_aktif'] || (int)$p['app_lulus']): ?>
                        <div class="cell-sub"><?= (int)$p['app_lulus'] ? e(t('Ada permohonan Lulus')) : e(sprintf(t('%d permohonan diproses'), (int)$p['app_aktif'])) ?></div>
                        <?php elseif ($tidakAktif): ?>
                        <div class="cell-sub"><?= e(t('Ditanda oleh Admin')) ?></div>
                        <?php endif; ?></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(lot_url($f, ['edit' => (int)$p['id'], 'page' => $page > 1 ? $page : null])) ?>" class="btn btn-outline-mbas btn-sm"><i class="bi bi-pencil"></i> <?= e(t('Edit')) ?></a>
                        <?php if ($tidakAktif): ?>
                        <button type="button" class="btn btn-light-mbas btn-sm" data-lot-status="vacant" data-id="<?= (int)$p['id'] ?>" data-lot="<?= e($p['lot_no']) ?>"><i class="bi bi-arrow-counterclockwise"></i> <?= e(t('Aktifkan Semula')) ?></button>
                        <?php elseif ((int)$p['app_aktif'] === 0): ?>
                        <button type="button" class="btn btn-light-mbas btn-sm" data-lot-status="inactive" data-id="<?= (int)$p['id'] ?>" data-lot="<?= e($p['lot_no']) ?>"><i class="bi bi-slash-circle"></i> <?= e(t('Tidak Tersedia')) ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, $perPage) ?>
    <?php endif; ?>
</div>

<!-- Modal pengesahan perubahan status lot -->
<div class="modal fade" id="modalLotStatus" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="lot.php">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="status">
            <input type="hidden" name="id" id="ls_id" value="">
            <input type="hidden" name="ke" id="ls_ke" value="">
            <input type="hidden" name="kembali" value="<?= e($kembali) ?>">
            <div class="modal-header">
                <h5 class="modal-title" id="ls_tajuk"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2"><?= e(t('No. Lot')) ?> <b id="ls_lot" data-no-i18n></b></p>
                <p class="mb-0 text-muted" id="ls_teks_inactive" hidden><?= e(t('Lot ini tidak akan dipaparkan sebagai Kosong dan tidak boleh dipilih oleh pemohon sehingga diaktifkan semula.')) ?></p>
                <p class="mb-0 text-muted" id="ls_teks_vacant" hidden><?= e(t('Lot ini akan boleh dipilih oleh pemohon semula jika tiada permohonan Lulus atau sewaan aktif.')) ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><?= e(t('Batal')) ?></button>
                <button type="submit" class="btn btn-mbas" id="ls_hantar"></button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('modalLotStatus'), modal = new bootstrap.Modal(el);
    var label = {
        inactive: [<?= json_encode(t('Tandakan Lot Tidak Tersedia')) ?>, <?= json_encode(t('Sahkan Tidak Tersedia')) ?>],
        vacant:   [<?= json_encode(t('Aktifkan Semula Lot')) ?>, <?= json_encode(t('Sahkan Aktifkan Semula')) ?>]
    };
    document.querySelectorAll('[data-lot-status]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var ke = btn.getAttribute('data-lot-status');
            document.getElementById('ls_id').value = btn.getAttribute('data-id');
            document.getElementById('ls_ke').value = ke;
            document.getElementById('ls_lot').textContent = btn.getAttribute('data-lot');
            document.getElementById('ls_tajuk').textContent = label[ke][0];
            document.getElementById('ls_hantar').textContent = label[ke][1];
            document.getElementById('ls_teks_inactive').hidden = ke !== 'inactive';
            document.getElementById('ls_teks_vacant').hidden = ke !== 'vacant';
            modal.show();
        });
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php';
