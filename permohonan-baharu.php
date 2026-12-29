<?php
/**
 * Permohonan Baharu (Pemohon) — borang permohonan sewaan Rumah Kedai MBAS.
 *  - Lot dipilih melalui Cari Lot Rumah Kedai ($_SESSION['lot_pilihan']); hanya lot Kosong / Tersedia.
 *  - Maklumat pemohon diambil daripada akaun yang log masuk (owners + users), baca sahaja.
 *  - Maklumat perniagaan, tujuan sewaan dan 3 dokumen sokongan wajib (PDF/JPG/PNG, maks. 5MB).
 *  - Semakan maklumat (modal) sebelum dihantar.
 *  - POST (CSRF): disahkan semula di pelayan; disimpan dalam `applications` (status submitted =
 *    Menunggu Semakan) + `application_documents` di dalam satu transaksi dengan kunci, supaya lot
 *    yang sama tidak boleh dipohon serentak. Fail disimpan dengan nama rawak dalam
 *    uploads/permohonan/<id>/ (akses web terus disekat).
 */
$PAGE = 'permohonan-baharu'; $TITLE = 'Permohonan Baharu'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/rumah_kedai.php';
require_once __DIR__ . '/includes/permohonan.php';

$me = current_user();
$siap = rk_ready() && permohonan_dokumen_ready();
$pemohon = db_row('SELECT o.id, o.full_name, o.ic_no, o.phone, o.address, u.email
                     FROM owners o JOIN users u ON u.id = o.user_id WHERE o.user_id = ?', [$me['uid']]);

/* Lot yang dipilih (sesi). Jika lot tidak lagi tersedia, pilihan dibatalkan. */
$lotId = (int)($_SESSION['lot_pilihan'] ?? 0);
$lot = ($lotId && $siap) ? rk_lot($lotId) : null;
$lotHilang = false;
if ($lotId && $siap && (!$lot || $lot['lot_status'] !== 'kosong')) {
    unset($_SESSION['lot_pilihan']);
    $lot = null; $lotHilang = true;
}

$form = ['business_name' => '', 'business_type' => '', 'purpose' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Saiz keseluruhan melebihi had pelayan → $_POST kosong (bukan serangan CSRF)
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        set_flash(e(t('Saiz fail yang dimuat naik terlalu besar. Maksimum 5MB setiap fail.')), false);
        header('Location: permohonan-baharu.php'); exit;
    }
    csrf_check();
    if (!$siap || !$pemohon) {
        set_flash(e(t('Permohonan tidak dapat dihantar buat masa ini. Sila hubungi kaunter MBAS.')), false);
        header('Location: permohonan-baharu.php'); exit;
    }
    if (!$lot) {
        set_flash(e(t('Lot yang anda pilih sebelum ini tidak lagi tersedia. Sila pilih lot lain.')), false);
        header('Location: cari-lot.php'); exit;
    }
    if ((int)($_POST['lot_id'] ?? 0) !== (int)$lot['id']) {   // borang lama selepas lot ditukar
        set_flash(e(t('Lot yang dipilih telah berubah. Sila semak semula borang sebelum menghantar.')), false);
        header('Location: permohonan-baharu.php'); exit;
    }

    $clean = fn($k) => trim(preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)($_POST[$k] ?? '')));
    $form = ['business_name' => $clean('business_name'), 'business_type' => $clean('business_type'), 'purpose' => $clean('purpose')];

    $len = fn($s) => mb_strlen($s);
    if ($form['business_name'] === '') $errors['business_name'] = 'Sila masukkan nama perniagaan.';
    elseif ($len($form['business_name']) < 3 || $len($form['business_name']) > 150) $errors['business_name'] = 'Nama perniagaan mesti antara 3 hingga 150 aksara.';
    if ($form['business_type'] === '') $errors['business_type'] = 'Sila masukkan jenis perniagaan.';
    elseif ($len($form['business_type']) > 100) $errors['business_type'] = 'Jenis perniagaan terlalu panjang (maksimum 100 aksara).';
    if ($form['purpose'] === '') $errors['purpose'] = 'Sila nyatakan tujuan sewaan.';
    elseif ($len($form['purpose']) < 20 || $len($form['purpose']) > 1000) $errors['purpose'] = 'Tujuan sewaan mesti antara 20 hingga 1000 aksara.';
    if (($_POST['akuan'] ?? '') !== '1') $errors['akuan'] = 'Sila tandakan akuan sebelum menghantar permohonan.';

    $fail = [];
    foreach (PERMOHONAN_DOKUMEN as $jenis => $label) {
        $f = $_FILES['dok_' . $jenis] ?? null;
        [$ext, $mime, $err] = permohonan_semak_fail($f);
        if ($err) { $errors['dok_' . $jenis] = $err; continue; }
        $asal = mb_substr(preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', basename((string)$f['name'])), 0, 255);
        $fail[$jenis] = ['tmp' => $f['tmp_name'], 'ext' => $ext, 'mime' => $mime, 'size' => (int)$f['size'], 'name' => $asal !== '' ? $asal : "$jenis.$ext"];
    }

    if (!$errors) {
        $pdo = db();
        $dir = null; $moved = []; $locked = false;
        try {
            $locked = (int)db_value("SELECT GET_LOCK('esewaan_permohonan_baharu', 10)") === 1;
            if (!$locked) throw new RuntimeException('lock');
            $pdo->beginTransaction();

            // Semakan semula di bawah kunci: lot mungkin baru sahaja dipohon / disewa
            $semasa = rk_lot($lot['id']);
            if (!$semasa || $semasa['lot_status'] !== 'kosong') throw new DomainException('lot');

            $ref = permohonan_ref_baharu();
            db_run("INSERT INTO applications (ref_no, user_id, premise_id, business_name, business_type, purpose, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'submitted')",
                   [$ref, $me['uid'], $lot['id'], $form['business_name'], $form['business_type'], $form['purpose']]);
            $aid = (int)$pdo->lastInsertId();

            $dir = __DIR__ . '/uploads/permohonan/' . $aid;
            if (!is_dir($dir) && !mkdir($dir, 0775, true)) throw new RuntimeException('mkdir');
            $docs = [];
            foreach ($fail as $jenis => $f) {
                $nama = $jenis . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $f['ext'];
                if (!move_uploaded_file($f['tmp'], "$dir/$nama")) throw new RuntimeException('move');
                $moved[] = "$dir/$nama";
                db_run('INSERT INTO application_documents (application_id, doc_type, file_path, original_name, mime_type, file_size, uploaded_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?)',
                       [$aid, $jenis, "uploads/permohonan/$aid/$nama", $f['name'], $f['mime'], $f['size'], $me['uid']]);
                $docs[$jenis] = $f['name'];
            }
            audit_log('application.create', 'applications', $aid, null, [
                'ref_no' => $ref, 'premise' => $lot['code'] . ' / ' . $lot['lot_no'], 'location' => $lot['location'],
                'business_name' => $form['business_name'], 'business_type' => $form['business_type'],
                'status' => 'submitted', 'documents' => $docs,
            ]);
            $pdo->commit();
            db_value("SELECT RELEASE_LOCK('esewaan_permohonan_baharu')");

            // Maklumkan Admin MBAS (jika penjanaan notifikasi dihidupkan — tetapan notif_auto)
            require_once __DIR__ . '/includes/notif.php';
            if (notif_auto_enabled()) {
                notif_send(permohonan_admin_ids(), 'application_new', 'Permohonan sewaan Rumah Kedai baharu',
                    "Permohonan $ref ({$pemohon['full_name']}) bagi lot {$lot['lot_no']}, {$lot['location']} menunggu semakan.", 'permohonan.php?id=' . $aid);
            }

            unset($_SESSION['lot_pilihan']);
            set_flash(sprintf(e(t('Permohonan %s berjaya dihantar. Status semasa: Menunggu Semakan. Pihak MBAS akan menyemak permohonan anda.')),
                              '<b class="mono">' . e($ref) . '</b>'));
            header('Location: permohonan-saya.php?id=' . $aid); exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($moved as $p) if (is_file($p)) unlink($p);         // fail bagi permohonan yang gagal sahaja
            if ($dir && is_dir($dir) && !glob("$dir/*")) rmdir($dir);
            if ($locked) db_value("SELECT RELEASE_LOCK('esewaan_permohonan_baharu')");
            if ($ex instanceof DomainException) {
                unset($_SESSION['lot_pilihan']);
                set_flash(e(t('Lot ini baru sahaja dipohon atau tidak lagi tersedia. Sila pilih lot lain.')), false);
                header('Location: cari-lot.php'); exit;
            }
            error_log('permohonan-baharu: ' . $ex->getMessage());
            $errors['_'] = 'Permohonan tidak dapat disimpan. Sila cuba lagi.';
        }
    }
}

require __DIR__ . '/includes/header.php';

/* Paparan ralat medan */
function pb_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function pb_err($errors, $k, $client = '')
{
    if (isset($errors[$k])) return '<div class="invalid-feedback d-block">' . e(t($errors[$k])) . '</div>';
    return $client !== '' ? '<div class="invalid-feedback">' . e(t($client)) . '</div>' : '';
}
/* Satu maklumat (label : nilai) */
function pb_info($label, $value, $mono = false)
{
    return '<div class="col-sm-6"><div class="pp-info-box"><div class="cell-sub">' . e(t($label)) . '</div>'
         . '<div class="fw-semibold text-break' . ($mono ? ' mono' : '') . '" data-no-i18n>' . ($value !== null && $value !== '' ? e($value) : '<span class="text-muted">—</span>') . '</div></div></div>';
}

page_header('Permohonan Baharu', t('Isi borang permohonan sewaan Rumah Kedai MBAS.'));

if (!$siap): ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Borang permohonan belum tersedia. Sila hubungi kaunter MBAS untuk maklumat lanjut.')) ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; return; endif;

if (!$pemohon): ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Maklumat pemohon bagi akaun anda tidak dijumpai. Sila hubungi kaunter MBAS.')) ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; return; endif;

if ($lotHilang): ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-info-circle-fill"></i><div><?= e(t('Lot yang anda pilih sebelum ini tidak lagi tersedia. Sila pilih lot lain.')) ?></div></div>
<?php endif;

if (!$lot): ?>
<div class="card-mbas">
    <div class="empty-state">
        <i class="bi bi-shop"></i>
        <h2 class="h5 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Anda belum memilih lot Rumah Kedai.')) ?></h2>
        <p class="mb-4"><?= e(t('Sila pilih lot yang Kosong / Tersedia melalui Cari Lot Rumah Kedai sebelum mengisi borang permohonan.')) ?></p>
        <a href="cari-lot.php" class="btn btn-mbas btn-sm"><i class="bi bi-search"></i> <?= e(t('Cari Lot Rumah Kedai')) ?></a>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; return; endif; ?>

<?php if (isset($errors['_'])): ?>
<div class="alert-mbas err mb-4"><i class="bi bi-x-circle-fill"></i><div><?= e(t($errors['_'])) ?> <?= e(t('Untuk keselamatan, sila pilih semula semua dokumen sokongan.')) ?></div></div>
<?php elseif ($errors): ?>
<div class="alert-mbas err mb-4"><i class="bi bi-x-circle-fill"></i><div><?= e(t('Permohonan belum dihantar. Sila betulkan ruangan yang ditandakan.')) ?> <?= e(t('Untuk keselamatan, sila pilih semula semua dokumen sokongan.')) ?></div></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" id="mohonForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="lot_id" value="<?= (int)$lot['id'] ?>">

    <!-- 1. Lot dipilih -->
    <div class="card-mbas pp-accent mb-4">
        <div class="card-head">
            <div><h2><span class="pp-no">1</span> <?= e(t('Lot Dipilih')) ?></h2><div class="sub"><?= e(t('Lot Rumah Kedai yang anda pohon')) ?></div></div>
            <?= rk_badge($lot['lot_status']) ?>
        </div>
        <div class="card-body-mbas">
            <div class="row g-3">
                <?= pb_info('No. Lot', $lot['lot_no']) ?>
                <?= pb_info('Kod Premis', $lot['code'], true) ?>
                <?= pb_info('Lokasi', $lot['location']) ?>
                <?= pb_info('Alamat', $lot['address']) ?>
                <?= pb_info('Saiz', $lot['size_desc']) ?>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="cari-lot.php?lot=<?= (int)$lot['id'] ?>" class="btn btn-outline-mbas btn-sm"><i class="bi bi-eye"></i> <?= e(t('Lihat Butiran')) ?></a>
                <a href="cari-lot.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-repeat"></i> <?= e(t('Tukar Lot')) ?></a>
            </div>
        </div>
    </div>

    <!-- 2. Maklumat pemohon (daripada akaun) -->
    <div class="card-mbas mb-4">
        <div class="card-head"><div><h2><span class="pp-no">2</span> <?= e(t('Maklumat Pemohon')) ?></h2><div class="sub"><?= e(t('Diambil daripada akaun anda')) ?></div></div></div>
        <div class="card-body-mbas">
            <div class="row g-3">
                <?= pb_info('Nama Penuh', $pemohon['full_name']) ?>
                <?= pb_info('No. Kad Pengenalan', $pemohon['ic_no'], true) ?>
                <?= pb_info('No. Telefon', $pemohon['phone']) ?>
                <?= pb_info('E-mel', $pemohon['email']) ?>
                <?= pb_info('Alamat', $pemohon['address']) ?>
            </div>
            <?php if (trim((string)($pemohon['address'] ?? '')) === ''): ?>
            <div class="alert-mbas warn mt-3 mb-0"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Alamat anda belum diisi. Sila kemas kini alamat di Profil Saya supaya MBAS mempunyai maklumat perhubungan yang lengkap.')) ?>
                <div class="mt-2"><a href="profil.php" class="btn btn-outline-mbas btn-sm"><i class="bi bi-person-gear"></i> <?= e(t('Kemas kini di Profil')) ?></a></div></div></div>
            <?php endif; ?>
            <div class="form-text mt-3"><i class="bi bi-info-circle"></i> <?= e(t('Jika maklumat ini tidak tepat, sila kemas kini di Profil Saya sebelum menghantar permohonan.')) ?></div>
        </div>
    </div>

    <!-- 3. Maklumat perniagaan & tujuan sewaan -->
    <div class="card-mbas mb-4">
        <div class="card-head"><div><h2><span class="pp-no">3</span> <?= e(t('Maklumat Perniagaan')) ?></h2><div class="sub"><?= e(t('Perniagaan yang akan dijalankan di lot ini')) ?></div></div></div>
        <div class="card-body-mbas">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="business_name"><?= e(t('Nama Perniagaan')) ?> <span class="req">*</span></label>
                    <input class="form-control<?= pb_inv($errors, 'business_name') ?>" id="business_name" name="business_name" value="<?= e($form['business_name']) ?>" required minlength="3" maxlength="150" placeholder="cth: Kedai Runcit Maju Jaya">
                    <?= pb_err($errors, 'business_name', 'Nama perniagaan mesti antara 3 hingga 150 aksara.') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="business_type"><?= e(t('Jenis Perniagaan')) ?> <span class="req">*</span></label>
                    <input class="form-control<?= pb_inv($errors, 'business_type') ?>" id="business_type" name="business_type" value="<?= e($form['business_type']) ?>" required maxlength="100" placeholder="cth: Runcit, Makanan & Minuman, Perkhidmatan">
                    <?= pb_err($errors, 'business_type', 'Sila masukkan jenis perniagaan.') ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="purpose"><?= e(t('Tujuan Sewaan')) ?> <span class="req">*</span></label>
                    <textarea class="form-control<?= pb_inv($errors, 'purpose') ?>" id="purpose" name="purpose" rows="4" required minlength="20" maxlength="1000" placeholder="Terangkan tujuan sewaan dan cadangan perniagaan anda"><?= e($form['purpose']) ?></textarea>
                    <div class="form-text d-flex justify-content-between"><span><?= e(t('Minimum 20 aksara.')) ?></span><span><span id="purposeCount"><?= mb_strlen($form['purpose']) ?></span>/1000</span></div>
                    <?= pb_err($errors, 'purpose', 'Tujuan sewaan mesti antara 20 hingga 1000 aksara.') ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Dokumen sokongan -->
    <div class="card-mbas mb-4">
        <div class="card-head"><div><h2><span class="pp-no">4</span> <?= e(t('Dokumen Sokongan')) ?></h2><div class="sub"><?= e(t('PDF, JPG atau PNG. Maksimum 5MB setiap fail.')) ?></div></div></div>
        <div class="card-body-mbas">
            <div class="row g-3">
                <?php foreach (PERMOHONAN_DOKUMEN as $jenis => $label): $k = 'dok_' . $jenis; ?>
                <div class="col-12"><div class="pp-upload">
                    <span class="pp-upload-ic"><i class="bi bi-cloud-arrow-up"></i></span>
                    <div class="pp-upload-body">
                    <label class="form-label" for="<?= $k ?>"><?= e(t($label)) ?> <span class="req">*</span></label>
                    <input type="file" class="form-control<?= pb_inv($errors, $k) ?>" id="<?= $k ?>" name="<?= $k ?>" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required data-doc>
                    <?= isset($errors[$k]) ? pb_err($errors, $k) : '<div class="invalid-feedback"></div>' ?>
                    </div>
                </div></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- 5. Akuan & tindakan -->
    <div class="card-mbas mb-4">
        <div class="card-head"><div><h2><span class="pp-no">5</span> <?= e(t('Akuan Pemohon')) ?></h2><div class="sub"><?= e(t('Semak dan hantar permohonan anda')) ?></div></div></div>
        <div class="card-body-mbas">
            <div class="form-check">
                <input class="form-check-input<?= pb_inv($errors, 'akuan') ?>" type="checkbox" value="1" id="akuan" name="akuan" required>
                <label class="form-check-label" for="akuan"><?= e(t('Saya mengaku bahawa semua maklumat yang diberikan adalah benar dan dokumen yang dimuat naik adalah sah. Saya faham permohonan ini tertakluk kepada semakan dan kelulusan MBAS.')) ?></label>
                <?= pb_err($errors, 'akuan', 'Sila tandakan akuan sebelum menghantar permohonan.') ?>
            </div>
            <div class="pp-actionbar">
                <span class="small text-muted"><i class="bi bi-shield-check"></i> <?= e(t('Anda boleh menyemak semula maklumat sebelum permohonan dihantar.')) ?></span>
                <div class="d-flex flex-wrap gap-2">
                <a href="portal.php" class="btn btn-light-mbas"><?= e(t('Batal')) ?></a>
                <button type="button" class="btn btn-mbas" id="btnSemak"><i class="bi bi-clipboard-check"></i> <?= e(t('Semak Permohonan')) ?></button>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Semakan maklumat sebelum dihantar -->
<div class="modal fade" id="modalSemak" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= e(t('Semak Permohonan Anda')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert-mbas warn mb-3"><i class="bi bi-info-circle-fill"></i><div><?= e(t('Sila pastikan semua maklumat di bawah adalah betul. Permohonan yang telah dihantar tidak boleh diubah.')) ?></div></div>
                <h6 class="fw-bold mb-2"><?= e(t('Lot Dipilih')) ?></h6>
                <div class="row g-2 mb-3">
                    <?= pb_info('No. Lot', $lot['lot_no']) ?>
                    <?= pb_info('Lokasi', $lot['location']) ?>
                </div>
                <h6 class="fw-bold mb-2"><?= e(t('Maklumat Pemohon')) ?></h6>
                <div class="row g-2 mb-3">
                    <?= pb_info('Nama Penuh', $pemohon['full_name']) ?>
                    <?= pb_info('No. Kad Pengenalan', $pemohon['ic_no'], true) ?>
                </div>
                <h6 class="fw-bold mb-2"><?= e(t('Maklumat Perniagaan')) ?></h6>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6"><div class="cell-sub"><?= e(t('Nama Perniagaan')) ?></div><div class="fw-semibold text-break" data-no-i18n data-rv="business_name"></div></div>
                    <div class="col-sm-6"><div class="cell-sub"><?= e(t('Jenis Perniagaan')) ?></div><div class="fw-semibold text-break" data-no-i18n data-rv="business_type"></div></div>
                    <div class="col-12"><div class="cell-sub"><?= e(t('Tujuan Sewaan')) ?></div><div class="text-break" style="white-space:pre-line" data-no-i18n data-rv="purpose"></div></div>
                </div>
                <h6 class="fw-bold mb-2"><?= e(t('Dokumen Sokongan')) ?></h6>
                <ul class="list-unstyled mb-0">
                    <?php foreach (PERMOHONAN_DOKUMEN as $jenis => $label): ?>
                    <li class="d-flex gap-2 mb-1"><i class="bi bi-file-earmark-check text-success"></i><div><span class="cell-sub"><?= e(t($label)) ?>:</span> <span class="fw-semibold text-break" data-no-i18n data-rv="dok_<?= $jenis ?>"></span></div></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><i class="bi bi-pencil"></i> <?= e(t('Kembali & Ubah')) ?></button>
                <button type="button" class="btn btn-mbas" id="btnHantar"><i class="bi bi-send"></i> <?= e(t('Hantar Permohonan')) ?></button>
            </div>
        </div>
    </div>
</div>

<!-- Mesej untuk semakan di pelayar (diterjemah oleh sistem BM/EN) -->
<div class="d-none" id="pbMsg">
    <span data-k="required"><?= e(t('Sila muat naik dokumen ini.')) ?></span>
    <span data-k="size"><?= e(t('Saiz fail melebihi 5MB.')) ?></span>
    <span data-k="type"><?= e(t('Format fail tidak dibenarkan. Hanya PDF, JPG atau PNG.')) ?></span>
    <span data-k="empty"><?= e(t('Fail kosong. Sila pilih fail lain.')) ?></span>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('mohonForm');
    if (!form) return;
    var MAX = <?= PERMOHONAN_DOKUMEN_MAX ?>, OK_EXT = ['pdf', 'jpg', 'jpeg', 'png'];
    var msg = function (k) { var s = document.querySelector('#pbMsg [data-k="' + k + '"]'); return s ? s.textContent : k; };
    var purpose = document.getElementById('purpose'), count = document.getElementById('purposeCount');
    purpose.addEventListener('input', function () { count.textContent = purpose.value.length; });

    function semakFail(inp) {
        var f = inp.files && inp.files[0], m = '';
        if (!f) m = msg('required');
        else if (f.size <= 0) m = msg('empty');
        else if (f.size > MAX) m = msg('size');
        else if (OK_EXT.indexOf((f.name.split('.').pop() || '').toLowerCase()) < 0) m = msg('type');
        inp.setCustomValidity(m);
        var fb = inp.parentNode.querySelector('.invalid-feedback');
        if (fb) { fb.textContent = m; fb.classList.toggle('d-block', m !== ''); }
        inp.classList.toggle('is-invalid', m !== '');
        return m === '';
    }
    function saiz(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

    form.querySelectorAll('[data-doc]').forEach(function (inp) { inp.addEventListener('change', function () { semakFail(inp); }); });
    form.querySelectorAll('input:not([type=file]), textarea').forEach(function (el) {
        var clear = function () {
            el.classList.remove('is-invalid');
            var fb = el.parentNode.querySelector('.invalid-feedback.d-block');
            if (fb) fb.classList.remove('d-block');
        };
        el.addEventListener('input', clear); el.addEventListener('change', clear);
    });

    var modal = new bootstrap.Modal(document.getElementById('modalSemak'));
    document.getElementById('btnSemak').addEventListener('click', function () {
        ['business_name', 'business_type', 'purpose'].forEach(function (id) { var el = document.getElementById(id); el.value = el.value.trim(); });
        count.textContent = purpose.value.length;
        var filesOk = true;
        form.querySelectorAll('[data-doc]').forEach(function (inp) { if (!semakFail(inp)) filesOk = false; });
        form.classList.add('was-validated');
        if (!form.checkValidity() || !filesOk) {
            var bad = form.querySelector(':invalid');
            if (bad) { bad.scrollIntoView({ behavior: 'smooth', block: 'center' }); bad.focus({ preventScroll: true }); }
            return;
        }
        ['business_name', 'business_type', 'purpose'].forEach(function (id) {
            document.querySelector('[data-rv="' + id + '"]').textContent = document.getElementById(id).value;
        });
        form.querySelectorAll('[data-doc]').forEach(function (inp) {
            var f = inp.files[0];
            document.querySelector('[data-rv="' + inp.name + '"]').textContent = f.name + ' (' + saiz(f.size) + ')';
        });
        modal.show();
    });
    document.getElementById('btnHantar').addEventListener('click', function () {
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + this.textContent.trim();
        form.submit();
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
