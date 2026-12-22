<?php
$PAGE = 'bayar'; $TITLE = 'Buat Pembayaran'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);

/* ---- Buat Pembayaran (pangkalan data) ----
 * Pemilik memilih bil yang belum dibayar, kemudian memuat naik bukti pindahan bank.
 * Rekod disimpan dalam `payments` (status under_review) + `payment_allocations`
 * (bil yang dibayar). Admin MBAS menyemak & mengesahkan di modul Pengesahan Bayaran;
 * resit hanya dikeluarkan selepas disahkan.
 * Fail bukti disahkan (jenis & saiz) dan disimpan dengan nama rawak dalam
 * uploads/bukti/ (akses web disekat oleh uploads/.htaccess).
 */
const MAX_UPLOAD = 5 * 1024 * 1024; // 5MB
$ALLOWED_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
const BULAN_BM = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];

$me = current_user();
$owner = db_row('SELECT id, full_name FROM owners WHERE user_id = ?', [$me['uid']]);

/**
 * Bil pemilik yang masih belum dijelaskan sepenuhnya.
 * balance = (amaun + caj lewat) - bayaran berjaya; in_review = ada bayaran yang sedang disemak.
 */
function owner_open_bills($ownerId)
{
    if (!$ownerId) return [];
    return db_run("SELECT b.id, b.bill_no, b.bill_month, b.due_date, b.amount, b.late_charge, b.status, b.rental_id,
                          r.account_no, p.lot_no,
                          b.amount + b.late_charge - IFNULL((SELECT SUM(a.amount) FROM payment_allocations a
                                JOIN payments py ON py.id = a.payment_id
                               WHERE a.bill_id = b.id AND py.status = 'successful'), 0) AS balance,
                          EXISTS (SELECT 1 FROM payment_allocations a JOIN payments py ON py.id = a.payment_id
                                   WHERE a.bill_id = b.id AND py.status IN ('pending', 'under_review')) AS in_review,
                          (b.due_date < CURDATE()) AS overdue
                     FROM rental_bills b
                     JOIN rentals r  ON r.id = b.rental_id
                     JOIN premises p ON p.id = r.premise_id
                    WHERE r.owner_id = ? AND b.status IN ('unpaid', 'partial')
                    ORDER BY b.bill_month", [$ownerId])->fetchAll();
}
function bill_label($ym) { $t = strtotime($ym); return BULAN_BM[(int)date('n', $t)] . ' ' . date('Y', $t); }

$errors = [];
$success = $_SESSION['pay_done'] ?? null;          // dipaparkan sekali selepas redirect (PRG)
if (isset($_GET['berjaya']) && $success) unset($_SESSION['pay_done']); else $success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $kaedah = $_POST['kaedah'] ?? '';
    $picked = array_values(array_unique(array_map('intval', (array)($_POST['bil'] ?? []))));
    $open = [];
    foreach (owner_open_bills($owner['id'] ?? 0) as $b) $open[(int)$b['id']] = $b;

    // Bil: mesti milik pemilik ini, belum dibayar & tidak sedang disemak, dari akaun sewaan yang sama
    $chosen = [];
    if (!$owner) $errors[] = 'Profil pemilik anda tidak dijumpai. Sila hubungi MBAS.';
    elseif (!$picked) $errors[] = 'Sila pilih sekurang-kurangnya satu bil untuk dibayar.';
    else {
        foreach ($picked as $id) {
            if (!isset($open[$id]) || (float)$open[$id]['balance'] <= 0) { $errors[] = 'Bil yang dipilih tidak sah atau telah dijelaskan.'; break; }
            if ($open[$id]['in_review']) { $errors[] = 'Bil ' . $open[$id]['bill_no'] . ' sedang dalam semakan MBAS dan tidak boleh dibayar semula.'; break; }
            $chosen[] = $open[$id];
        }
        if (!$errors && count(array_unique(array_column($chosen, 'rental_id'))) > 1) $errors[] = 'Sila bayar bil bagi satu akaun sewaan pada satu masa.';
    }

    if (in_array($kaedah, ['fpx', 'qr'], true)) {
        if (!$errors) $errors[] = 'Gerbang pembayaran dalam talian (FPX / DuitNow QR) belum disambungkan. Sila gunakan pindahan bank & muat naik bukti buat masa ini.';
    } elseif ($kaedah !== 'bank') {
        $errors[] = 'Sila pilih kaedah pembayaran.';
    } else {
        $ref = trim($_POST['rujukan'] ?? '');
        $tarikh = $_POST['tarikh'] ?? '';
        $d = DateTime::createFromFormat('!Y-m-d', $tarikh);
        if ($ref === '') $errors[] = 'Sila masukkan no. rujukan transaksi bank.';
        elseif (mb_strlen($ref) > 50) $errors[] = 'No. rujukan transaksi terlalu panjang (maksimum 50 aksara).';
        if (!$d || $d->format('Y-m-d') !== $tarikh) $errors[] = 'Tarikh bayaran tidak sah.';
        elseif ($d > new DateTime('today')) $errors[] = 'Tarikh bayaran tidak boleh melebihi tarikh hari ini.';
        elseif ($d < new DateTime('-1 year')) $errors[] = 'Tarikh bayaran terlalu lama. Sila hubungi MBAS.';

        $f = $_FILES['bukti'] ?? null;
        $ext = null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'Sila muat naik bukti pembayaran.';
        } elseif ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Muat naik gagal. Sila cuba lagi.';
        } elseif ($f['size'] > MAX_UPLOAD) {
            $errors[] = 'Saiz fail melebihi 5MB.';
        } else {
            $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : ($f['type'] ?? '');
            $ext = $ALLOWED_MIME[$mime] ?? null;
            if (!$ext) $errors[] = 'Format fail tidak dibenarkan. Hanya JPG, PNG atau PDF.';
        }

        if (!$errors) {
            $dir = __DIR__ . '/uploads/bukti';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) {
                $errors[] = 'Fail tidak dapat disimpan. Sila hubungi pentadbir.';
            } else {
                $total = round(array_sum(array_map(fn($b) => (float)$b['balance'], $chosen)), 2);
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    db_run("INSERT INTO payments (payment_ref, rental_id, paid_by_user_id, method, channel, amount, bank_ref, proof_file, status, paid_at)
                            VALUES (?, ?, ?, 'bank_transfer', 'Pindahan Bank (bukti)', ?, ?, ?, 'under_review', ?)",
                           ['TMP-' . bin2hex(random_bytes(8)), $chosen[0]['rental_id'], $me['uid'], $total, $ref, "uploads/bukti/$name", $tarikh . ' 00:00:00']);
                    $pid = (int)$pdo->lastInsertId();
                    $payRef = 'BK-' . str_pad((string)$pid, 4, '0', STR_PAD_LEFT);
                    db_run('UPDATE payments SET payment_ref = ? WHERE id = ?', [$payRef, $pid]);
                    foreach ($chosen as $b) {
                        db_run('INSERT INTO payment_allocations (payment_id, bill_id, amount) VALUES (?, ?, ?)', [$pid, $b['id'], round((float)$b['balance'], 2)]);
                    }
                    // Maklumkan Super Admin & Admin yang ada modul Pengesahan Bayaran
                    db_run("INSERT INTO notifications (user_id, type, title, message, link)
                            SELECT u.id, 'payment_review', 'Bukti pembayaran baharu', ?, 'pengesahan.php'
                              FROM users u JOIN roles ro ON ro.id = u.role_id
                             WHERE u.status = 'active' AND (ro.code = 'superadmin' OR EXISTS (
                                   SELECT 1 FROM user_permissions up JOIN modules m ON m.id = up.module_id
                                    WHERE up.user_id = u.id AND m.code = 'pengesahan'))",
                           [$me['name'] . " menghantar bukti pembayaran $payRef (" . rm($total) . ') untuk disemak.']);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    @unlink("$dir/$name");
                    error_log('[eSewaan MBAS] Simpan pembayaran gagal: ' . $e->getMessage());
                    $errors[] = 'Pembayaran tidak dapat disimpan. Sila cuba lagi.';
                }
                if (!$errors) {
                    audit_log('payment.submit', 'payments', $pid, null,
                              ['payment_ref' => $payRef, 'amount' => $total, 'bills' => array_column($chosen, 'bill_no')]);
                    $_SESSION['pay_done'] = ['ref' => $payRef, 'file' => $f['name'], 'bank' => $ref, 'amount' => $total,
                                             'bills' => array_map(fn($b) => bill_label($b['bill_month']), $chosen)];
                    header('Location: bayar.php?berjaya=1'); exit;
                }
            }
        }
    }
}

require __DIR__ . '/includes/header.php';

$bills = owner_open_bills($owner['id'] ?? 0);
$acc = $bills[0] ?? db_row('SELECT r.account_no, p.lot_no FROM rentals r JOIN premises p ON p.id = r.premise_id
                             WHERE r.owner_id = ? ORDER BY r.status = \'active\' DESC, r.id DESC LIMIT 1', [$owner['id'] ?? 0]);
$picked = array_map('intval', (array)($_POST['bil'] ?? []));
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
                <div><dt>Jumlah</dt><dd class="fw-bold"><?= rm($success['amount']) ?></dd></div>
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
<?= csrf_field() ?>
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
                <?php if (!$bills): ?>
                    <p class="text-muted mb-0"><i class="bi bi-check-circle me-1"></i>Tiada bil yang perlu dibayar.</p>
                <?php endif; ?>
                <?php foreach ($bills as $b):
                    $st = $b['in_review'] ? 'Dalam Semakan' : ($b['overdue'] ? 'Tunggakan' : 'Baharu');
                    $checked = $picked ? in_array((int)$b['id'], $picked, true) : ($st === 'Tunggakan'); ?>
                    <label class="bill-check">
                        <input type="checkbox" class="form-check-input mt-0" name="bil[]" value="<?= (int)$b['id'] ?>" data-amt="<?= (float)$b['balance'] ?>" <?= $b['in_review'] ? 'disabled' : ($checked ? 'checked' : '') ?>>
                        <div class="grow">
                            <div class="fw-bold"><?= e(bill_label($b['bill_month'])) ?> <span class="mono small text-muted ms-1"><?= e($b['bill_no']) ?></span></div>
                            <div class="small text-muted">Tarikh akhir <?= date('d/m/Y', strtotime($b['due_date'])) ?><?= $b['late_charge'] > 0 ? ' · termasuk caj lewat ' . rm($b['late_charge']) : '' ?></div>
                        </div>
                        <?= status_badge($st) ?>
                        <strong class="ms-2"><?= rm($b['balance']) ?></strong>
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
                    <?php // Akaun bank MBAS daripada Tetapan Sistem → Kaedah Pembayaran (jika belum diisi, teks asal dipaparkan)
                    $bankInfo = array_column(db_run("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('pay_bank_name', 'pay_bank_account', 'pay_bank_holder')")->fetchAll(), 'setting_value', 'setting_key');
                    $bankTxt = !empty($bankInfo['pay_bank_name']) && !empty($bankInfo['pay_bank_account'])
                        ? e($bankInfo['pay_bank_name'] . ' ' . $bankInfo['pay_bank_account'] . (!empty($bankInfo['pay_bank_holder']) ? ' (' . $bankInfo['pay_bank_holder'] . ')' : ''))
                        : '[Nama bank &amp; no. akaun rasmi MBAS]'; ?>
                    <div>Pindahan ke akaun <strong><?= $bankTxt ?></strong>. Nyatakan no. akaun sewaan <strong class="mono"><?= e($acc['account_no'] ?? '—') ?></strong> sebagai rujukan.</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">No. Rujukan Transaksi Bank</label><input class="form-control" name="rujukan" placeholder="cth: MBB 8812 4471" value="<?= e($_POST['rujukan'] ?? '') ?>"></div>
                    <div class="col-md-6"><label class="form-label">Tarikh Bayaran</label><input type="date" class="form-control" name="tarikh" max="<?= date('Y-m-d') ?>" value="<?= e($_POST['tarikh'] ?? date('Y-m-d')) ?>"></div>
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
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted">Premis</span><strong><?= e($acc['lot_no'] ?? '—') ?></strong></div>
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted">No. Akaun</span><strong class="mono"><?= e($acc['account_no'] ?? '—') ?></strong></div>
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
