<?php
/**
 * Pengurusan Lot Rumah Kedai — Admin MBAS (modul `sewaan`).
 *  - Senarai lot Rumah Kedai (lokasi is_rumah_kedai = 1 & aktif), carian, penapis status, jumlah ikut status.
 *  - Tambah Lot / Edit Lot (?tambah=1 | ?edit=ID) — POST aksi=simpan (CSRF). Butiran Lot (?lihat=ID).
 *  - Tandakan Tidak Tersedia (premises.status = inactive) / Aktifkan Semula (premises.status = vacant) — POST aksi=status (CSRF).
 *  - Status paparan dikira oleh rk_sql_status() (sama seperti Cari Lot): Kosong / Dalam Proses Permohonan / Tidak Tersedia.
 *  - Tiada fungsi padam. Lot yang ada permohonan aktif atau Lulus tidak boleh ditukar lokasi / no. lot.
 *  - Semua perubahan dibuat di bawah kunci yang sama dengan Permohonan Baharu (esewaan_permohonan_baharu)
 *    supaya semakan permohonan aktif tidak bertembung dengan permohonan yang sedang dihantar.
 *  - Jadual premises & locations sedia ada. Medan premises.location_detail (Alamat / Keterangan Lokasi Terperinci)
 *    ditambah melalui database/migrasi_lot_alamat.sql; jika migrasi belum dijalankan, medan ini disembunyikan.
 */
$PAGE = 'lot'; $TITLE = 'Pengurusan Lot Rumah Kedai'; $ALLOW = ['admin']; $PERM = 'sewaan';
$PAGE_CSS = ['assets/css/lot.css?v=5'];   // gaya khusus halaman Pengurusan Lot sahaja
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW, 'sewaan');
require_once __DIR__ . '/includes/rumah_kedai.php';

$siap = rk_ready();
const LOT_KUNCI = 'esewaan_permohonan_baharu';
$len = fn($s) => mb_strlen($s);

/** Lokasi Rumah Kedai aktif (untuk pilihan borang & penapis). */
$lokasi = $siap ? db_run("SELECT id, code, name, total_units FROM locations WHERE is_rumah_kedai = 1 AND status = 'active' ORDER BY code")->fetchAll() : [];
$lokasiIds = array_map(fn($l) => (int)$l['id'], $lokasi);

/** Adakah medan premises.location_detail wujud (migrasi_lot_alamat.sql telah dijalankan)? */
function lot_detail_ready()
{
    static $ok = null;
    if ($ok === null) $ok = (bool)db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
                                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'premises' AND COLUMN_NAME = 'location_detail'");
    return $ok;
}
$adaDetail = $siap && lot_detail_ready();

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
                          ' . (lot_detail_ready() ? 'p.location_detail' : 'NULL') . ' AS location_detail, p.created_at, p.updated_at,
                          l.name AS location, (' . rk_sql_status() . ') AS lot_status
                   ' . rk_lot_from() . ' AND p.id = ?', [(int)$id]);
}


/** Tetingkap pengesahan Tandakan Tidak Tersedia / Aktifkan Semula (Senarai & Butiran Lot). */
function lot_modal_status($kembali)
{ ?>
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
<?php }

/** Butang Tandakan Tidak Tersedia / Aktifkan Semula bagi satu lot ('' jika tiada tindakan dibenarkan). */
function lot_btn_status(array $p, $aktif, $ringkas = false)
{
    if ($p['premise_status'] !== 'vacant') { $ke = 'vacant'; $ic = 'bi-arrow-counterclockwise'; $lbl = t('Aktifkan Semula'); }
    elseif ((int)$aktif === 0)            { $ke = 'inactive'; $ic = 'bi-slash-circle'; $lbl = t('Tidak Tersedia'); }
    else return '';
    // $ringkas: ikon sahaja (senarai), teks penuh dalam tooltip & aria-label
    return '<button type="button" class="btn btn-light-mbas btn-sm" data-lot-status="' . $ke . '" data-id="' . (int)$p['id'] . '" data-lot="' . e($p['lot_no']) . '"'
         . ($ringkas ? ' title="' . e($lbl) . '" aria-label="' . e($lbl) . '"><i class="bi ' . $ic . '"></i>' : '><i class="bi ' . $ic . '"></i> ' . e($lbl))
         . '</button>';
}

/** Item menu Tindakan: Tandakan Tidak Tersedia / Aktifkan Semula ('' jika tiada tindakan dibenarkan). */
function lot_menu_status(array $p, $aktif)
{
    if ($p['premise_status'] !== 'vacant') { $ke = 'vacant'; $ic = 'bi-arrow-counterclockwise'; $lbl = 'Aktifkan Semula'; }
    elseif ((int)$aktif === 0)            { $ke = 'inactive'; $ic = 'bi-slash-circle'; $lbl = 'Tandakan Tidak Tersedia'; }
    else return '<li><span class="dropdown-item-text small text-muted"><i class="bi bi-info-circle"></i> ' . e(t('Permohonan sedang diproses')) . '</span></li>';
    return '<li><button type="button" class="dropdown-item" data-lot-status="' . $ke . '" data-id="' . (int)$p['id'] . '" data-lot="' . e($p['lot_no']) . '"><i class="bi ' . $ic . '"></i> ' . e(t($lbl)) . '</button></li>';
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
            'location_detail' => $adaDetail ? trim(preg_replace(['/[\x00-\x1F\x7F]+/u', '/ {2,}/'], ' ', (string)($_POST['location_detail'] ?? ''))) : '',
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
        if ($len($form['location_detail']) > 255) $errors['location_detail'] = 'Alamat / keterangan lokasi terlalu panjang (maksimum 255 aksara).';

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
                if ($adaDetail) $nilai[] = $form['location_detail'] !== '' ? $form['location_detail'] : null;
                $colDetail = $adaDetail ? ', location_detail' : '';
                if ($mod === 'tambah') {
                    // Kod dalaman unik dijana oleh sistem (bukan no. lot rasmi): RKL-<id>
                    db_run("INSERT INTO premises (code, location_id, lot_no, category, size_desc, monthly_rent, status, notes$colDetail)
                            VALUES (?, ?, ?, 'kedai', ?, ?, 'vacant', ?" . ($adaDetail ? ', ?' : '') . ')', array_merge(['TMP-' . bin2hex(random_bytes(6))], $nilai));
                    $id = (int)$pdo->lastInsertId();
                    db_run("UPDATE premises SET code = ? WHERE id = ?", [sprintf('RKL-%05d', $id), $id]);
                    audit_log('lot.create', 'premises', $id, null, array_filter(['location_id' => $form['location_id'], 'lot_no' => $form['lot_no'],
                              'location_detail' => $adaDetail ? $nilai[5] : null], fn($v) => $v !== null));
                } else {
                    db_value('SELECT id FROM premises WHERE id = ? FOR UPDATE', [$id]);
                    // Semak semula di bawah kunci: permohonan mungkin baru sahaja dihantar
                    $k = lot_permohonan_kiraan($id);
                    $tukar = $form['location_id'] !== (int)$editLot['location_id'] || $form['lot_no'] !== $editLot['lot_no'];
                    if ($tukar && ((int)$k['aktif'] + (int)$k['lulus']) > 0) throw new DomainException('kunci');
                    $lama = [(int)$editLot['location_id'], $editLot['lot_no'], $editLot['size_desc'], number_format((float)$editLot['monthly_rent'], 2, '.', ''), $editLot['notes']];
                    if ($adaDetail) $lama[] = $editLot['location_detail'];
                    if ($nilai === $lama) {   // tiada perubahan: tiada UPDATE / audit log
                        $pdo->rollBack();
                        set_flash(sprintf(e(t('Tiada perubahan dibuat pada lot %s.')), '<b>' . e($form['lot_no']) . '</b>'));
                        db_value('SELECT RELEASE_LOCK(?)', [LOT_KUNCI]);
                        header('Location: ' . $back); exit;
                    }
                    db_run('UPDATE premises SET location_id = ?, lot_no = ?, size_desc = ?, monthly_rent = ?, notes = ?' . ($adaDetail ? ', location_detail = ?' : '') . ' WHERE id = ?', array_merge($nilai, [$id]));
                    $kunciAudit = ['location_id', 'lot_no', 'size_desc', 'monthly_rent', 'notes', 'location_detail'];
                    $ubah = [];
                    foreach ($nilai as $i => $v) if ($v !== $lama[$i]) $ubah[] = $i;   // log medan yang berubah sahaja
                    audit_log('lot.update', 'premises', $id,
                        array_combine(array_map(fn($i) => $kunciAudit[$i], $ubah), array_map(fn($i) => $lama[$i], $ubah)),
                        ['lot_no' => $form['lot_no']] + array_combine(array_map(fn($i) => $kunciAudit[$i], $ubah), array_map(fn($i) => $nilai[$i], $ubah)));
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
        $form = ['location_id' => $f['lokasi'], 'lot_no' => '', 'size_desc' => '', 'monthly_rent' => '', 'notes' => '', 'location_detail' => ''];
    } elseif (isset($_GET['edit'])) {
        $editLot = lot_admin((int)$_GET['edit']);
        if (!$editLot) { set_flash(e(t('Lot tidak dijumpai.')), false); header('Location: lot.php'); exit; }
        $mod = 'edit';
        $kiraan = lot_permohonan_kiraan($editLot['id']);
        $form = ['location_id' => (int)$editLot['location_id'], 'lot_no' => $editLot['lot_no'], 'size_desc' => (string)$editLot['size_desc'],
                 'monthly_rent' => (float)$editLot['monthly_rent'] > 0 ? number_format((float)$editLot['monthly_rent'], 2, '.', '') : '0',
                 'notes' => (string)$editLot['notes'], 'location_detail' => (string)$editLot['location_detail']];
    } elseif (isset($_GET['lihat'])) {
        $editLot = lot_admin((int)$_GET['lihat']);
        if (!$editLot) { set_flash(e(t('Lot tidak dijumpai.')), false); header('Location: lot.php'); exit; }
        $mod = 'lihat';
        $kiraan = lot_permohonan_kiraan($editLot['id']);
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
        $where .= ' AND (l.name LIKE ? OR p.lot_no LIKE ? OR p.code LIKE ?' . ($adaDetail ? ' OR p.location_detail LIKE ?' : '') . ')';
        array_push($args, $like, $like, $like); if ($adaDetail) $args[] = $like;
    }
    if ($f['lokasi']) { $where .= ' AND l.id = ?'; $args[] = $f['lokasi']; }
    // Bilangan bagi setiap tab status (mengikut carian & lokasi semasa)
    $tabJumlah = ['' => 0, 'kosong' => 0, 'proses' => 0, 'tidak_tersedia' => 0];
    foreach (db_run("SELECT ($st) AS s, COUNT(*) AS n " . rk_lot_from() . $where . ' GROUP BY s', $args)->fetchAll() as $r) {
        $tabJumlah[$r['s']] = (int)$r['n']; $tabJumlah[''] += (int)$r['n'];
    }
    if ($f['status'] !== '') { $where .= " AND ($st) = ?"; $args[] = $f['status']; }
    $total = (int)db_value('SELECT COUNT(*) ' . rk_lot_from() . $where, $args);
    $page = min($page, max(1, (int)ceil($total / $perPage)));
    $in = "'" . implode("','", PERMOHONAN_DALAM_PROSES) . "'";
    $appCols = permohonan_ready()
        ? ", (SELECT COUNT(*) FROM applications a WHERE a.premise_id = p.id AND a.status IN ($in)) AS app_aktif,
             (SELECT COUNT(*) FROM applications a WHERE a.premise_id = p.id AND a.status = 'approved') AS app_lulus"
        : ', 0 AS app_aktif, 0 AS app_lulus';
    $lots = db_run("SELECT p.id, p.code, p.lot_no, p.size_desc, p.monthly_rent, p.status AS premise_status, p.notes,
                           " . ($adaDetail ? 'p.location_detail' : 'NULL') . " AS location_detail, l.name AS location, ($st) AS lot_status $appCols
                    " . rk_lot_from() . $where . '
                    ORDER BY l.code, p.lot_no LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $args)->fetchAll();
}

$CRUMB = ['tambah' => 'Tambah Lot', 'edit' => 'Edit Lot', 'lihat' => 'Butiran Lot'][$mod ?? ''] ?? 'Pengurusan Lot Rumah Kedai';
require __DIR__ . '/includes/header.php';
$kembali = lot_url($f, ['page' => $page > 1 ? $page : null]);

if (!$siap): ?>
<?php page_header('Pengurusan Lot Rumah Kedai'); ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Maklumat lokasi Rumah Kedai belum tersedia.')) ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; return; endif;

/* ================================================================ BUTIRAN LOT */
if ($mod === 'lihat'):
    $p = $editLot;
    $kembaliLihat = lot_url($f, ['lihat' => (int)$p['id'], 'page' => $page > 1 ? $page : null]);
    $tiada = '<span class="text-muted">' . e(t('Belum direkodkan')) . '</span>';
    page_header('Butiran Lot', t('Maklumat penuh lot Rumah Kedai.'),
        '<a href="' . e($kembali) . '" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-left"></i> ' . e(t('Kembali ke Senarai Lot')) . '</a>');
    $info = [
        ['No. Lot Rasmi MBAS', '<span class="fw-semibold" data-no-i18n>' . e($p['lot_no']) . '</span>', 'bi-hash'],
        ['Kod Sistem', '<span class="mono" data-no-i18n>' . e($p['code']) . '</span>', 'bi-upc'],
        ['Lokasi Rumah Kedai', '<span data-no-i18n>' . e($p['location']) . '</span>', 'bi-geo-alt'],
        ['Keluasan', $p['size_desc'] ? '<span data-no-i18n>' . e($p['size_desc']) . '</span>' : $tiada, 'bi-aspect-ratio'],
        ['Kadar Sewa Bulanan', (float)$p['monthly_rent'] > 0 ? rm($p['monthly_rent']) : '<span class="text-muted">' . e(t('Ditetapkan oleh MBAS')) . '</span>', 'bi-cash-stack'],
        ['Status Lot', rk_badge($p['lot_status']), 'bi-flag'],
    ]; ?>
<div class="card-mbas">
    <div class="card-head">
        <div><h2><i class="bi bi-shop"></i> <?= e(t('Lot')) ?> <span data-no-i18n><?= e($p['lot_no']) ?></span></h2>
            <div class="sub"><span data-no-i18n><?= e($p['location']) ?></span> · <?= rk_badge($p['lot_status']) ?></div></div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(lot_url($f, ['edit' => (int)$p['id'], 'page' => $page > 1 ? $page : null])) ?>" class="btn btn-outline-mbas btn-sm"><i class="bi bi-pencil"></i> <?= e(t('Edit Lot')) ?></a>
            <?= lot_btn_status($p, $kiraan['aktif']) ?>
        </div>
    </div>
    <div class="card-body-mbas">
        <div class="row g-3">
            <?php foreach ($info as [$lbl, $val, $ic]): ?>
            <div class="col-sm-6 col-xl-4"><div class="pp-info-box">
                <div class="cell-sub"><i class="bi <?= $ic ?>"></i> <?= e(t($lbl)) ?></div>
                <div class="fw-semibold text-break"><?= $val ?></div>
            </div></div>
            <?php endforeach; ?>
            <?php if ($adaDetail): ?>
            <div class="col-12"><div class="pp-info-box">
                <div class="cell-sub"><i class="bi bi-signpost-split"></i> <?= e(t('Alamat / Keterangan Lokasi Terperinci')) ?></div>
                <div class="fw-semibold text-break" style="white-space:pre-line"><?= $p['location_detail'] ? '<span data-no-i18n>' . e($p['location_detail']) . '</span>' : $tiada ?></div>
            </div></div>
            <?php endif; ?>
            <div class="col-12"><div class="pp-info-box">
                <div class="cell-sub"><i class="bi bi-chat-left-text"></i> <?= e(t('Catatan Admin')) ?></div>
                <div class="fw-semibold text-break" style="white-space:pre-line"><?= $p['notes'] ? '<span data-no-i18n>' . e($p['notes']) . '</span>' : '<span class="text-muted">—</span>' ?></div>
            </div></div>
        </div>
        <div class="small text-muted mt-3">
            <i class="bi bi-clipboard-check"></i> <?= e(sprintf(t('Rekod permohonan: %d (%d dalam proses, %d Lulus)'), (int)$kiraan['semua'], (int)$kiraan['aktif'], (int)$kiraan['lulus'])) ?>
            · <?= e(t('Dikemas kini')) ?> <?= date('d/m/Y, h:i A', strtotime($p['updated_at'])) ?>
        </div>
    </div>
</div>
<?php lot_modal_status($kembaliLihat); require __DIR__ . '/includes/footer.php'; return; endif;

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
            <?php if ($adaDetail): ?>
            <div class="col-12">
                <label class="form-label" for="location_detail"><?= e(t('Alamat / Keterangan Lokasi Terperinci')) ?></label>
                <textarea class="form-control<?= $inv('location_detail') ?>" id="location_detail" name="location_detail" rows="2" maxlength="255" placeholder="<?= e(t('cth. Medan Raja, Blok A, Tingkat Bawah, bersebelahan premis ...')) ?>"><?= e($form['location_detail']) ?></textarea>
                <div class="form-text"><?= e(t('Boleh dibiarkan kosong jika maklumat belum diperoleh.')) ?></div>
                <?= $err('location_detail') ?>
            </div>
            <?php endif; ?>
            <div class="col-12">
                <label class="form-label" for="notes"><?= e(t('Catatan Admin')) ?></label>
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
    '<a href="' . e(lot_url($f, ['tambah' => 1])) . '" class="btn btn-mbas btn-sm"><i class="bi bi-plus-lg"></i> ' . e(t('Tambah Lot')) . '</a>');

/** Nilai paparan satu lot untuk panel Maklumat Lot Terpilih (sudah ikut bahasa semasa). */
$lotPanel = function (array $p) use ($f, $page) {
    return [
        'id'     => (int)$p['id'],
        'no'     => (string)$p['lot_no'],
        'kod'    => (string)$p['code'],
        'lokasi' => (string)$p['location'],
        'alamat' => $p['location_detail'] ? (string)$p['location_detail'] : t('Belum direkodkan'),
        'saiz'   => $p['size_desc'] ? (string)$p['size_desc'] : t('Belum direkodkan'),
        'sewa'   => (float)$p['monthly_rent'] > 0 ? rm($p['monthly_rent']) : t('Ditetapkan oleh MBAS'),
        'status' => (string)$p['lot_status'],
        'url'    => lot_url($f, ['lihat' => (int)$p['id'], 'page' => $page > 1 ? $page : null]),
    ];
};
$pilihan = $lots ? $lotPanel($lots[0]) : null; ?>

<div class="stat-grid lot-stats">
    <?= stat_card('Jumlah Lot', number_format($semua), 'bi-shop', t('Keseluruhan lot')) ?>
    <?= stat_card('Lot Tersedia', number_format($jumlah['kosong']), 'bi-check-circle', t('Boleh dipohon'), 'green') ?>
    <?= stat_card('Dalam Proses', number_format($jumlah['proses']), 'bi-hourglass-split', t('Sedang diproses'), 'yellow') ?>
    <?= stat_card('Tidak Tersedia', number_format($jumlah['tidak_tersedia']), 'bi-slash-circle', t('Lulus, disewa atau tidak aktif'), 'red') ?>
</div>

<form class="card-mbas lot-filter" method="get" action="lot.php" data-server-filter>
    <div class="lot-filter-q search-box"><i class="bi bi-search"></i>
        <input type="search" class="form-control" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="<?= e(t($adaDetail ? 'Cari no. lot, kod sistem, lokasi atau alamat...' : 'Cari lokasi atau no. lot...')) ?>" aria-label="<?= e(t('Carian')) ?>"></div>
    <div class="lot-filter-sel"><i class="bi bi-geo-alt"></i>
        <select class="form-select" name="lokasi" aria-label="<?= e(t('Lokasi')) ?>">
            <option value=""><?= e(t('Semua Lokasi')) ?></option>
            <?php foreach ($lokasi as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $f['lokasi'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="lot-filter-sel"><i class="bi bi-funnel"></i>
        <select class="form-select" name="status" aria-label="<?= e(t('Status')) ?>">
            <?php foreach (['' => 'Semua Status', 'kosong' => 'Tersedia', 'proses' => 'Dalam Proses', 'tidak_tersedia' => 'Tidak Tersedia'] as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e(t($label)) ?> (<?= number_format($tabJumlah[$k]) ?>)</option>
            <?php endforeach; ?>
        </select></div>
    <button type="submit" class="btn btn-mbas"><i class="bi bi-search"></i> <?= e(t('Cari')) ?></button>
    <?php if ($f['q'] !== '' || $f['lokasi'] || $f['status'] !== ''): ?><a href="lot.php" class="btn btn-link btn-sm lot-filter-reset"><?= e(t('Set semula')) ?></a><?php endif; ?>
</form>

<div class="lot-layout">
<div class="card-mbas lot-list">
    <div class="card-head lot-list-head"><div><h2><i class="bi bi-list-ul"></i> <?= e(t('Senarai Lot Rumah Kedai')) ?></h2><div class="sub"><?= e(sprintf(t('%d lot'), $total)) ?></div></div></div>
    <?php if (!$lots): ?>
        <div class="empty-state">
            <i class="bi bi-buildings"></i>
            <p class="mb-0"><?= e(t($semua ? 'Tiada lot sepadan dengan carian atau penapis.' : 'Belum ada lot Rumah Kedai direkodkan. Klik Tambah Lot untuk merekod lot berdasarkan maklumat rasmi MBAS.')) ?></p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas lot-table mb-0">
            <thead><tr>
                <th><?= e(t('No. Lot')) ?></th><th><?= e(t('Kod Sistem')) ?></th><th><?= e(t('Lokasi')) ?></th>
                <?php if ($adaDetail): ?><th><?= e(t('Alamat / Keterangan')) ?></th><?php endif; ?>
                <th><?= e(t('Status')) ?></th>
                <th class="text-end"><?= e(t('Tindakan')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($lots as $i => $p):
                $tidakAktif = $p['premise_status'] !== 'vacant';
                $qPage = $page > 1 ? $page : null;
                $d = $lotPanel($p); ?>
                <tr class="lot-row<?= $i === 0 ? ' is-selected' : '' ?>" tabindex="0" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
                    data-lot-no="<?= e($d['no']) ?>" data-lot-kod="<?= e($d['kod']) ?>" data-lot-lokasi="<?= e($d['lokasi']) ?>"
                    data-lot-alamat="<?= e($d['alamat']) ?>" data-lot-saiz="<?= e($d['saiz']) ?>" data-lot-sewa="<?= e($d['sewa']) ?>"
                    data-lot-keadaan="<?= e($d['status']) ?>" data-lot-url="<?= e($d['url']) ?>">
                    <td class="lot-no"><span class="fw-semibold" data-no-i18n><?= e($p['lot_no']) ?></span></td>
                    <td class="text-nowrap"><span class="mono" data-no-i18n><?= e($p['code']) ?></span></td>
                    <td class="lot-lokasi" data-no-i18n><?= e($p['location']) ?></td>
                    <?php if ($adaDetail): ?>
                    <td class="lot-alamat" data-no-i18n<?= $p['location_detail'] ? ' title="' . e($p['location_detail']) . '"' : '' ?>><?= $p['location_detail']
                        ? e(mb_strimwidth($p['location_detail'], 0, 80, '…'))
                        : '<span class="text-muted small">' . e(t('Keterangan lokasi belum direkodkan')) . '</span>' ?></td>
                    <?php endif; ?>
                    <td class="lot-status"><?= rk_badge($p['lot_status']) ?>
                        <?php if ((int)$p['app_aktif'] || (int)$p['app_lulus']): ?>
                        <div class="cell-sub"><?= (int)$p['app_lulus'] ? e(t('Ada permohonan Lulus')) : e(sprintf(t('%d permohonan diproses'), (int)$p['app_aktif'])) ?></div>
                        <?php elseif ($tidakAktif): ?>
                        <div class="cell-sub"><?= e(t('Ditanda oleh Admin')) ?></div>
                        <?php endif; ?></td>
                    <td class="text-end text-nowrap">
                        <div class="btn-group">
                            <a href="<?= e($d['url']) ?>" class="btn btn-outline-mbas btn-sm" title="<?= e(t('Lihat Butiran')) ?>" aria-label="<?= e(t('Lihat Butiran')) ?>"><i class="bi bi-eye"></i><span class="lot-lihat-teks"> <?= e(t('Lihat')) ?></span></a>
                            <button type="button" class="btn btn-outline-mbas btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="<?= e(t('Tindakan lain')) ?>" title="<?= e(t('Tindakan lain')) ?>"></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="<?= e(lot_url($f, ['edit' => (int)$p['id'], 'page' => $qPage])) ?>"><i class="bi bi-pencil"></i> <?= e(t('Edit Lot')) ?></a></li>
                                <?= lot_menu_status($p, $p['app_aktif']) ?>
                            </ul>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, $perPage) ?>
    <?php endif; ?>
</div>

<aside class="card-mbas lot-panel" aria-live="polite">
    <div class="card-head"><div><h2><i class="bi bi-info-circle-fill"></i> <?= e(t('Maklumat Lot Terpilih')) ?></h2></div></div>
    <div class="card-body-mbas">
    <?php if (!$pilihan): ?>
        <p class="text-muted small mb-0"><?= e(t('Tiada lot untuk dipaparkan.')) ?></p>
    <?php else: ?>
        <dl class="lot-panel-dl">
            <dt><?= e(t('No. Lot Rasmi MBAS')) ?></dt><dd class="fw-semibold" data-no-i18n data-panel="no"><?= e($pilihan['no']) ?></dd>
            <dt><?= e(t('Kod Sistem')) ?></dt><dd class="mono" data-no-i18n data-panel="kod"><?= e($pilihan['kod']) ?></dd>
            <dt><?= e(t('Lokasi')) ?></dt><dd data-no-i18n data-panel="lokasi"><?= e($pilihan['lokasi']) ?></dd>
            <?php if ($adaDetail): ?><dt><?= e(t('Alamat')) ?></dt><dd data-no-i18n data-panel="alamat"><?= e($pilihan['alamat']) ?></dd><?php endif; ?>
            <dt><?= e(t('Keluasan')) ?></dt><dd data-no-i18n data-panel="saiz"><?= e($pilihan['saiz']) ?></dd>
            <dt><?= e(t('Kadar Sewa')) ?></dt><dd data-no-i18n data-panel="sewa"><?= e($pilihan['sewa']) ?></dd>
            <dt><?= e(t('Status')) ?></dt><dd>
                <?php foreach (array_keys(LOT_STATUS) as $kod): ?>
                <span data-panel-status="<?= e($kod) ?>"<?= $pilihan['status'] === $kod ? '' : ' hidden' ?>><?= rk_badge($kod) ?></span>
                <?php endforeach; ?></dd>
        </dl>
        <a href="<?= e($pilihan['url']) ?>" class="btn btn-mbas w-100" data-panel="url"><i class="bi bi-file-earmark-text"></i> <?= e(t('Lihat Butiran Lengkap')) ?> <i class="bi bi-arrow-right"></i></a>
        <p class="lot-panel-hint"><i class="bi bi-hand-index"></i> <?= e(t('Klik pada baris lot untuk melihat maklumatnya di sini.')) ?></p>
    <?php endif; ?>
    </div>
</aside>
</div>

<?php if ($pilihan): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var panel = document.querySelector('.lot-panel');
    var rows = document.querySelectorAll('.lot-row');
    if (!panel || !rows.length) return;
    function pilih(row) {
        rows.forEach(function (r) { r.classList.remove('is-selected'); r.setAttribute('aria-selected', 'false'); });
        row.classList.add('is-selected'); row.setAttribute('aria-selected', 'true');
        ['no', 'kod', 'lokasi', 'alamat', 'saiz', 'sewa'].forEach(function (k) {
            var el = panel.querySelector('[data-panel="' + k + '"]');
            if (el) el.textContent = row.getAttribute('data-lot-' + k) || '';
        });
        var st = row.getAttribute('data-lot-keadaan');
        panel.querySelectorAll('[data-panel-status]').forEach(function (b) { b.hidden = b.getAttribute('data-panel-status') !== st; });
        var a = panel.querySelector('[data-panel="url"]');
        if (a) a.setAttribute('href', row.getAttribute('data-lot-url'));
    }
    rows.forEach(function (row) {
        row.addEventListener('click', function (ev) {
            if (ev.target.closest('a, button, .dropdown-menu')) return;   // pautan & menu Tindakan kekal seperti biasa
            pilih(row);
            if (window.matchMedia('(max-width: 1199.98px)').matches) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
        row.addEventListener('keydown', function (ev) {
            if (ev.target !== row) return;
            if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); pilih(row); }
        });
    });
});
</script>
<?php endif; ?>


<?php lot_modal_status($kembali); require __DIR__ . '/includes/footer.php';
