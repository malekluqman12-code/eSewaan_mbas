<?php
$PAGE = 'bayar'; $TITLE = 'Buat Pembayaran'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';

/* ---- Pemprosesan muat naik bukti bayaran ----
 * Fail disahkan (jenis & saiz) dan disimpan dengan nama rawak.
 * Rekod pembayaran belum disimpan ke pangkalan data (demo).
 */
$errors = [];
$success = null;
const MAX_UPLOAD = 5 * 1024 * 1024; // 5MB
$ALLOWED_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kaedah = $_POST['kaedah'] ?? '';
    $bills  = $_POST['bil'] ?? [];
    if (!$bills) $errors[] = 'Sila pilih sekurang-kurangnya satu bil untuk dibayar.';

    if ($kaedah === 'bank') {
        $f = $_FILES['bukti'] ?? null;
        $ref = trim($_POST['rujukan'] ?? '');
        if ($ref === '') $errors[] = 'Sila masukkan no. rujukan transaksi bank.';
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Sila muat naik bukti pembayaran.';
        } elseif ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Muat naik gagal. Sila cuba lagi.';
        } elseif ($f['size'] > MAX_UPLOAD) {
            $errors[] = 'Saiz fail melebihi 5MB.';
        } else {
            $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : ($f['type'] ?? '');
            if (!isset($ALLOWED_MIME[$mime])) {
                $errors[] = 'Format fail tidak dibenarkan. Hanya JPG, PNG atau PDF.';
            } elseif (!$errors) {
                $dir = __DIR__ . '/uploads/bukti';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ALLOWED_MIME[$mime];
                if (move_uploaded_file($f['tmp_name'], "$dir/$name")) {
                    $success = ['ref' => 'BK-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)), 'file' => $f['name'], 'bank' => $ref, 'bills' => $bills];
                } else {
                    $errors[] = 'Fail tidak dapat disimpan. Sila hubungi pentadbir.';
                }
            }
        }
    } elseif (in_array($kaedah, ['fpx', 'qr'], true) && !$errors) {
        $errors[] = 'Gerbang pembayaran dalam talian (FPX / DuitNow QR) belum disambungkan. Sila gunakan pindahan bank & muat naik bukti buat masa ini.';
    } elseif (!$errors) {
        $errors[] = 'Sila pilih kaedah pembayaran.';
    }
}

$unpaid = array_filter($OWNER_BILLS, fn($b) => !$b[6]);
?>

<?php page_header('Buat Pembayaran', 'Bayar bil sewa premis anda atau muat naik bukti pembayaran bank.'); ?>

<?php if ($success): ?>
    <div class="card-mbas mb-4">
        <div class="card-body-mbas text-center py-5">
            <div class="stat-icon mx-auto mb-3" style="width:64px;height:64px;font-size:1.8rem;background:#E6F5EE;color:#1E8E5A"><i class="bi bi-check-lg"></i></div>
            <h2 class="h4 fw-bold">Bukti Pembayaran Dihantar</h2>
            <p class="text-muted mb-4">Bukti anda telah diterima dan akan disemak oleh pihak MBAS dalam tempoh 1–3 hari bekerja.<br>Resit rasmi akan dikeluarkan selepas pembayaran disahkan.</p>
            <dl class="info-grid text-start mx-auto mb-4" style="max-width:460px">
                <div><dt>No. Rujukan</dt><dd class="mono text-mbas"><?= e($success['ref']) ?></dd></div>
                <div><dt>Status</dt><dd><?= status_badge('Dalam Semakan') ?></dd></div>
                <div><dt>Bil</dt><dd><?= e(implode(', ', $success['bills'])) ?></dd></div>
                <div><dt>Rujukan Bank</dt><dd><?= e($success['bank']) ?></dd></div>
                <div style="grid-column:1/-1"><dt>Fail</dt><dd><?= e($success['file']) ?></dd></div>
            </dl>
            <a href="sejarah-saya.php" class="btn btn-mbas"><i class="bi bi-clock-history"></i> Lihat Sejarah Pembayaran</a>
            <a href="portal.php" class="btn btn-light-mbas">Kembali ke Dashboard</a>
        </div>
    </div>
<?php else: ?>

<?php if ($errors): ?>
    <div class="login-error mb-4" style="align-items:flex-start"><i class="bi bi-exclamation-circle-fill"></i><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" id="payForm">
<div class="row g-4">
    <div class="col-lg-8">
        <div class="steps">
            <span class="step on"><b>1</b> Pilih Bil</span><span class="sep"></span>
            <span class="step on"><b>2</b> Kaedah Bayaran</span><span class="sep"></span>
            <span class="step" id="step3"><b>3</b> Bukti / Pengesahan</span>
        </div>

        <div class="card-mbas">
            <div class="card-head"><div><h2>1. Pilih Bil</h2><div class="sub">Bil yang belum dijelaskan</div></div></div>
            <div class="card-body-mbas">
                <?php foreach ($unpaid as [$bln, $no, $amt, $caj, $akhir, $st]): $tot = $amt + $caj; ?>
                    <label class="bill-check">
                        <input type="checkbox" class="form-check-input mt-0" name="bil[]" value="<?= e($bln) ?>" data-amt="<?= $tot ?>" <?= $st === 'Tunggakan' ? 'checked' : '' ?>>
                        <div class="grow">
                            <div class="fw-bold"><?= e($bln) ?> <span class="mono small text-muted ms-1"><?= $no ?></span></div>
                            <div class="small text-muted">Tarikh akhir <?= $akhir ?><?= $caj ? ' · termasuk caj lewat ' . rm($caj) : '' ?></div>
                        </div>
                        <?= status_badge($st) ?>
                        <strong class="ms-2"><?= rm($tot) ?></strong>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card-mbas">
            <div class="card-head"><div><h2>2. Kaedah Bayaran</h2></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-4"><label class="pay-method"><input type="radio" name="kaedah" value="fpx"><span class="pm"><i class="bi bi-bank"></i><span><strong>FPX</strong><small>Perbankan internet</small></span></span></label></div>
                    <div class="col-md-4"><label class="pay-method"><input type="radio" name="kaedah" value="qr"><span class="pm"><i class="bi bi-qr-code"></i><span><strong>DuitNow QR</strong><small>Imbas &amp; bayar</small></span></span></label></div>
                    <div class="col-md-4"><label class="pay-method"><input type="radio" name="kaedah" value="bank" checked><span class="pm"><i class="bi bi-cloud-upload"></i><span><strong>Pindahan Bank</strong><small>Muat naik bukti</small></span></span></label></div>
                </div>
            </div>
        </div>

        <div class="card-mbas" id="bukti">
            <div class="card-head"><div><h2>3. Muat Naik Bukti Pembayaran</h2><div class="sub">Untuk bayaran melalui pindahan bank / ATM / kaunter bank</div></div></div>
            <div class="card-body-mbas">
                <div class="alert-mbas mb-4">
                    <i class="bi bi-bank2"></i>
                    <div>Pindahan ke akaun <strong>[Nama bank &amp; no. akaun rasmi MBAS]</strong>. Nyatakan no. akaun sewaan <strong class="mono"><?= e($OWNER_PREMIS['akaun']) ?></strong> sebagai rujukan.</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">No. Rujukan Transaksi Bank</label><input class="form-control" name="rujukan" placeholder="cth: MBB 8812 4471" value="<?= e($_POST['rujukan'] ?? '') ?>"></div>
                    <div class="col-md-6"><label class="form-label">Tarikh Bayaran</label><input type="date" class="form-control" name="tarikh" value="<?= date('Y-m-d') ?>"></div>
                </div>
                <label class="dropzone" id="dropzone">
                    <input type="file" name="bukti" id="buktiInput" accept=".jpg,.jpeg,.png,.pdf" hidden>
                    <i class="bi bi-cloud-arrow-up"></i>
                    <div class="dz-title">Klik atau seret fail ke sini</div>
                    <div class="dz-sub">JPG, PNG atau PDF · maksimum 5MB</div>
                    <div class="dz-file" id="dzFile"></div>
                </label>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card-mbas" style="position:sticky;top:90px">
            <div class="card-head"><div><h2>Ringkasan Bayaran</h2></div></div>
            <div class="card-body-mbas">
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted">Premis</span><strong><?= e($OWNER_PREMIS['lot']) ?></strong></div>
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted">No. Akaun</span><strong class="mono"><?= e($OWNER_PREMIS['akaun']) ?></strong></div>
                <div class="d-flex justify-content-between small mb-3"><span class="text-muted">Bil dipilih</span><strong id="billCount">0</strong></div>
                <div class="doc-total mt-0 mb-3">
                    <span class="small fw-bold text-muted">JUMLAH</span>
                    <strong id="totalAmt">RM 0.00</strong>
                </div>
                <button type="submit" class="btn btn-mbas w-100" id="submitBtn"><i class="bi bi-send"></i> Hantar Bukti Pembayaran</button>
                <p class="small text-muted mt-3 mb-0"><i class="bi bi-shield-lock me-1"></i>Maklumat anda dilindungi. Resit rasmi dikeluarkan selepas pengesahan.</p>
            </div>
        </div>
    </div>
</div>
</form>

<script>
(function () {
    var boxes = document.querySelectorAll('input[name="bil[]"]');
    function total() {
        var t = 0, n = 0;
        boxes.forEach(function (b) { if (b.checked) { t += parseFloat(b.dataset.amt); n++; } });
        document.getElementById('totalAmt').textContent = 'RM ' + t.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('billCount').textContent = n;
    }
    boxes.forEach(function (b) { b.addEventListener('change', total) }); total();

    function method() {
        var bank = document.querySelector('input[name=kaedah]:checked').value === 'bank';
        document.getElementById('bukti').style.display = bank ? '' : 'none';
        document.getElementById('submitBtn').innerHTML = bank ? '<i class="bi bi-send"></i> Hantar Bukti Pembayaran' : '<i class="bi bi-lock"></i> Teruskan ke Pembayaran';
    }
    document.querySelectorAll('input[name=kaedah]').forEach(function (r) { r.addEventListener('change', method) }); method();

    var dz = document.getElementById('dropzone'), inp = document.getElementById('buktiInput'), out = document.getElementById('dzFile');
    function show() { if (inp.files.length) { out.innerHTML = '<i class="bi bi-paperclip"></i> ' + inp.files[0].name; document.getElementById('step3').classList.add('on'); } }
    inp.addEventListener('change', show);
    ['dragover', 'dragenter'].forEach(function (ev) { dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { dz.addEventListener(ev, function () { dz.classList.remove('drag'); }); });
    dz.addEventListener('drop', function (e) { e.preventDefault(); inp.files = e.dataTransfer.files; show(); });
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
