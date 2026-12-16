<?php
/**
 * Pendaftaran akaun portal Pemilik Premis (pangkalan data + OTP e-mel).
 *
 * Aliran:
 *   1. Pemilik isi borang -> akaun dicipta dengan status `pending_otp`
 *      (BELUM berdaftar: tidak boleh log masuk, tidak dipaparkan kepada Admin).
 *   2. Kod OTP 6 digit dihantar ke e-mel -> halaman sahkan-otp.php.
 *   3. Selepas OTP disahkan -> status `pending_approval` (Admin semak & luluskan).
 * Admin tidak mendaftar di sini — Admin dijemput oleh Super Admin.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/otp.php';

if (current_user()) { header('Location: ' . home_for(user_role())); exit; }

$f = [
    'name' => trim($_POST['name'] ?? ''),
    'ic' => trim($_POST['ic'] ?? ''),
    'phone' => trim($_POST['phone'] ?? ''),
    'email' => strtolower(trim($_POST['email'] ?? '')),
];
$errors = [];

/**
 * Akaun `pending_otp` yang tidak pernah disahkan boleh diganti oleh pendaftaran
 * baharu (supaya e-mel / No. KP tidak "terkunci" oleh pendaftaran yang terbengkalai).
 */
function remove_unverified($uid)
{
    // Profil pemilik yang dicipta oleh pendaftaran itu (tiada sewaan) dipadam;
    // profil yang direkod Admin (ada sewaan) dikekalkan — user_id dikosongkan oleh FK.
    db_run('DELETE o FROM owners o WHERE o.user_id = ? AND o.approved_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM rentals r WHERE r.owner_id = o.id)', [$uid]);
    db_run("DELETE FROM users WHERE id = ? AND status = 'pending_otp'", [$uid]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $icDigits = preg_replace('/\D/', '', $f['ic']);
    $phoneDigits = preg_replace('/\D/', '', $f['phone']);
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');

    // Rekod sedia ada dengan e-mel / No. KP yang sama
    $byEmail = filter_var($f['email'], FILTER_VALIDATE_EMAIL) ? db_row('SELECT id, status FROM users WHERE email = ?', [$f['email']]) : null;
    $byIc = preg_match('/^\d{12}$/', $icDigits)
        ? db_row('SELECT o.id AS owner_id, u.id AS user_id, u.status FROM owners o LEFT JOIN users u ON u.id = o.user_id WHERE o.ic_no = ?', [$icDigits])
        : null;

    if (mb_strlen($f['name']) < 3) $errors['name'] = 'Sila masukkan nama penuh seperti dalam kad pengenalan.';
    if (!preg_match('/^\d{12}$/', $icDigits)) $errors['ic'] = 'No. kad pengenalan mesti 12 digit (cth: 780512-02-5531).';
    elseif ($byIc && $byIc['user_id'] && $byIc['status'] !== 'pending_otp') $errors['ic'] = 'No. kad pengenalan ini telah didaftarkan. Sila log masuk atau hubungi MBAS.';
    if (!preg_match('/^0\d{8,10}$/', $phoneDigits)) $errors['phone'] = 'No. telefon tidak sah (cth: 012-345 6789).';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Alamat e-mel tidak sah.';
    elseif ($byEmail && $byEmail['status'] !== 'pending_otp') $errors['email'] = 'E-mel ini telah didaftarkan.';
    if (strlen($p1) < 8 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $errors['password'] = 'Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.';
    elseif ($p1 !== $p2) $errors['password2'] = 'Pengesahan kata laluan tidak sepadan.';
    if (empty($_POST['setuju'])) $errors['setuju'] = 'Sila sahkan maklumat dan persetujuan sebelum mendaftar.';

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            // Ganti pendaftaran lama yang tidak pernah disahkan (e-mel / No. KP sama)
            if ($byEmail) remove_unverified((int)$byEmail['id']);
            if ($byIc && $byIc['user_id'] && $byIc['status'] === 'pending_otp') remove_unverified((int)$byIc['user_id']);

            db_run("INSERT INTO users (role_id, name, email, phone, password_hash, status)
                    VALUES (?, ?, ?, ?, ?, 'pending_otp')",
                   [role_id('pemilik'), $f['name'], $f['email'], $f['phone'], password_hash($p1, PASSWORD_DEFAULT)]);
            $uid = (int)$pdo->lastInsertId();

            // Profil pemilik: pautkan kepada rekod sedia ada (direkod Admin) jika No. KP sama
            $ownerId = db_value('SELECT id FROM owners WHERE ic_no = ? AND user_id IS NULL', [$icDigits]);
            if ($ownerId) {
                db_run('UPDATE owners SET user_id = ? WHERE id = ?', [$uid, $ownerId]);
            } else {
                db_run('INSERT INTO owners (user_id, full_name, ic_no, phone) VALUES (?, ?, ?, ?)', [$uid, $f['name'], $icDigits, $f['phone']]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[eSewaan MBAS] Pendaftaran gagal: ' . $e->getMessage());
            $errors['email'] = 'Pendaftaran tidak dapat disimpan. Sila cuba lagi.';
        }

        if (!$errors) {
            audit_log('owner.register', 'users', $uid, null, ['email' => $f['email']], $uid);
            $_SESSION['otp_uid'] = $uid;
            $sent = otp_issue(['uid' => $uid, 'name' => $f['name'], 'email' => $f['email']]);
            if (!$sent['ok']) set_flash($sent['error'], false);
            header('Location: sahkan-otp.php');
            exit;
        }
    }
}

function fld_err($errors, $k) { return isset($errors[$k]) ? '<div class="field-error"><i class="bi bi-exclamation-circle"></i> ' . e($errors[$k]) . '</div>' : ''; }
function inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
?>
<!doctype html>
<html lang="<?= html_lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar Akaun Pemilik Premis | <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/mbas.css?v=10" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=11" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body>
<?= lang_switcher('lang-switch-float') ?>
<div class="login-page">

    <section class="login-hero">
        <div class="hero-top hero-top-crest">
            <img src="assets/images/logo-rasmi-mbas-daftar.png" class="hero-crest" width="576" height="589"
                 alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
            <span class="hero-portal">
                <span class="stripe"><i style="background:#F4C542"></i><i style="background:#fff"></i><i style="background:#D92732"></i></span>
                PORTAL RASMI <?= strtoupper(ORG_NAME) ?>
            </span>
        </div>
        <div class="hero-content">
            <h2>Daftar akaun portal Pemilik Premis.</h2>
            <p>Urus sewaan premis anda secara dalam talian — semak bil, buat pembayaran dan muat turun resit rasmi pada bila-bila masa.</p>
            <div class="hero-features">
                <div><i class="bi bi-1-circle"></i> Isi maklumat diri &amp; sahkan e-mel dengan kod OTP</div>
                <div><i class="bi bi-2-circle"></i> MBAS mengesahkan maklumat anda (1–3 hari bekerja)</div>
                <div><i class="bi bi-3-circle"></i> Log masuk menggunakan e-mel &amp; kata laluan</div>
            </div>
        </div>
        <div class="hero-foot">&copy; <?= date('Y') ?> <?= ORG_NAME ?></div>
    </section>

    <section class="login-panel">
        <div class="login-card" style="max-width:520px">
            <div class="login-brand">
                <?= mbas_logo('lg') ?>
                <h1>Daftar Akaun <span>Pemilik Premis</span></h1>
                <p>Sistem eSewaan MBAS · <?= ORG_NAME ?></p>
            </div>

            <?php if ($errors): ?>
                <div class="login-error" id="formError"><i class="bi bi-exclamation-circle-fill"></i> <span>Sila semak semula <?= count($errors) ?> maklumat yang ditanda.</span></div>
            <?php else: ?>
                <div class="login-error d-none" id="formError" role="alert"><i class="bi bi-exclamation-circle-fill"></i> <span></span></div>
            <?php endif; ?>

            <form class="login-box" method="post" action="daftar.php" novalidate>
                <?= csrf_field() ?>
                <div class="form-section">Maklumat Pemilik</div>
                <div class="row g-3 mb-1">
                    <div class="col-12">
                        <label class="form-label" for="name">Nama Penuh <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'name') ?>" id="name" name="name" value="<?= e($f['name']) ?>" placeholder="Seperti dalam kad pengenalan" autocomplete="name" required>
                        <?= fld_err($errors, 'name') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="ic">No. Kad Pengenalan <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'ic') ?>" id="ic" name="ic" value="<?= e($f['ic']) ?>" placeholder="780512-02-5531" inputmode="numeric" maxlength="14" required>
                        <?= fld_err($errors, 'ic') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="phone">No. Telefon <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'phone') ?>" id="phone" name="phone" value="<?= e($f['phone']) ?>" placeholder="012-345 6789" inputmode="tel" autocomplete="tel" required>
                        <?= fld_err($errors, 'phone') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="email">E-mel <span class="req">*</span></label>
                        <input type="email" class="form-control<?= inv($errors, 'email') ?>" id="email" name="email" value="<?= e($f['email']) ?>" placeholder="nama@contoh.com" autocomplete="email" required>
                        <?= fld_err($errors, 'email') ?>
                    </div>
                </div>

                <div class="form-section">Kata Laluan</div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="password">Kata Laluan <span class="req">*</span></label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control<?= inv($errors, 'password') ?>" id="password" name="password" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Papar kata laluan"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="pw-meter" id="pwMeter" aria-hidden="true"><i></i><i></i><i></i></div>
                        <div class="pw-strength" id="pwStrength" aria-live="polite"><span>Kekuatan kata laluan:</span> <strong>—</strong></div>
                        <?= fld_err($errors, 'password') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="password2">Sahkan Kata Laluan <span class="req">*</span></label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control<?= inv($errors, 'password2') ?>" id="password2" name="password2" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="pw-toggle" data-toggle-password="password2" aria-label="Papar kata laluan"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="pw-match" id="pwMatch" aria-live="polite"></div>
                        <?= fld_err($errors, 'password2') ?>
                    </div>
                    <div class="col-12">
                        <ul class="pw-rules" id="pwRules">
                            <li data-rule="len"><i class="bi bi-circle"></i> Sekurang-kurangnya 8 aksara</li>
                            <li data-rule="alpha"><i class="bi bi-circle"></i> Mengandungi huruf</li>
                            <li data-rule="digit"><i class="bi bi-circle"></i> Mengandungi nombor</li>
                        </ul>
                    </div>
                </div>

                <div class="form-check consent mt-4 mb-4<?= isset($errors['setuju']) ? ' is-invalid' : '' ?>">
                    <input class="form-check-input" type="checkbox" id="setuju" name="setuju" value="1" <?= !empty($_POST['setuju']) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="setuju">
                        Saya mengesahkan maklumat di atas adalah benar dan bersetuju maklumat peribadi saya digunakan oleh <?= ORG_NAME ?> bagi tujuan pengurusan sewaan premis.
                    </label>
                    <?= fld_err($errors, 'setuju') ?>
                </div>

                <button type="submit" class="btn btn-mbas btn-login"><i class="bi bi-person-plus"></i> Daftar Akaun</button>
            </form>

            <p class="login-help">Sudah mempunyai akaun? <a href="login.php" class="fw-semibold">Log masuk di sini</a></p>
            <p class="login-help mt-2" style="font-size:.74rem">Pendaftaran ini untuk <strong>Pemilik Premis</strong> sahaja. Akaun pentadbir MBAS diwujudkan melalui jemputan Super Admin.</p>
        </div>
    </section>
</div>
<script src="assets/js/app.js?v=3"></script>
<script>
(function () {
    // Format automatik No. KP: 780512-02-5531
    var ic = document.getElementById('ic');
    if (ic) ic.addEventListener('input', function () {
        var d = ic.value.replace(/\D/g, String()).slice(0, 12), o = d.slice(0, 6);
        if (d.length > 6) o += '-' + d.slice(6, 8);
        if (d.length > 8) o += '-' + d.slice(8);
        ic.value = o;
    });
    var form = document.querySelector('form.login-box');
    var pw = document.getElementById('password'), pw2 = document.getElementById('password2');

    // Meter & label kekuatan kata laluan + senarai syarat
    var meter = document.getElementById('pwMeter'), label = document.querySelector('#pwStrength strong');
    var LEVEL = [null, 'Lemah', 'Sederhana', 'Kuat'];
    function strength() {
        var v = pw.value, ok = { len: v.length >= 8, alpha: /[A-Za-z]/.test(v), digit: /\d/.test(v) }, s = 0;
        if (ok.len) s++;
        if (ok.alpha && ok.digit) s++;
        if (s === 2 && (v.length >= 12 || /[^A-Za-z0-9]/.test(v))) s++;
        if (v && s === 0) s = 1;
        meter.className = 'pw-meter s' + (v ? s : 0);
        label.textContent = v ? LEVEL[s] : '\u2014';
        label.className = v ? 'lv' + s : String();
        document.querySelectorAll('#pwRules li').forEach(function (li) {
            var pass = ok[li.getAttribute('data-rule')];
            li.classList.toggle('ok', pass);
            li.querySelector('i').className = pass ? 'bi bi-check-circle-fill' : 'bi bi-circle';
        });
    }
    function match() {
        var box = document.getElementById('pwMatch');
        if (!pw2.value) { box.textContent = String(); box.className = 'pw-match'; return; }
        var same = pw.value === pw2.value;
        if (!same && pw2.classList.contains("is-invalid")) { box.textContent = String(); box.className = "pw-match"; return; }   // ralat sudah dipaparkan di bawah
        box.innerHTML = '<i class="bi ' + (same ? 'bi-check-circle-fill' : 'bi-x-circle-fill') + '"></i> ';
        box.appendChild(document.createTextNode(same ? 'Kata laluan sepadan.' : 'Kata laluan belum sepadan.'));
        box.className = 'pw-match ' + (same ? 'ok' : 'no');
    }
    pw.addEventListener('input', function () { strength(); match(); });
    pw2.addEventListener('input', match);
    if (pw.value) strength();

    // Pengesahan input di pelayar (syarat sama seperti pelayan dalam daftar.php)
    var RULES = {
        name: function (v) { return v.trim().length >= 3 ? 0 : 'Sila masukkan nama penuh seperti dalam kad pengenalan.'; },
        ic: function (v) { return /^\d{12}$/.test(v.replace(/\D/g, String())) ? 0 : 'No. kad pengenalan mesti 12 digit (cth: 780512-02-5531).'; },
        phone: function (v) { return /^0\d{8,10}$/.test(v.replace(/\D/g, String())) ? 0 : 'No. telefon tidak sah (cth: 012-345 6789).'; },
        email: function (v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? 0 : 'Alamat e-mel tidak sah.'; },
        password: function (v) { return v.length >= 8 && /[A-Za-z]/.test(v) && /\d/.test(v) ? 0 : 'Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.'; },
        password2: function (v) { return !v ? 'Sila masukkan semula kata laluan.' : (v === pw.value ? 0 : 'Pengesahan kata laluan tidak sepadan.'); },
        setuju: function (v, el) { return el.checked ? 0 : 'Sila sahkan maklumat dan persetujuan sebelum mendaftar.'; }
    };
    function holder(el) { return el.type === 'checkbox' ? el.closest('.consent') : el.closest('[class*="col-"]'); }
    function check(el) {
        var msg = RULES[el.name](el.value, el), h = holder(el), box = h.querySelector('.field-error');
        el.classList.toggle('is-invalid', !!msg);
        if (el.type === 'checkbox') h.classList.toggle('is-invalid', !!msg);
        if (el === pw2) match();
        if (!msg) { if (box) box.remove(); return true; }
        if (!box) { box = document.createElement('div'); box.className = 'field-error'; h.appendChild(box); }
        box.innerHTML = '<i class="bi bi-exclamation-circle"></i> ';
        box.appendChild(document.createTextNode(msg));
        return false;
    }
    Object.keys(RULES).forEach(function (n) {
        var el = form.elements[n];
        if (!el) return;
        // Semak apabila pengguna meninggalkan medan; selepas itu semak semasa menaip
        el.addEventListener(el.type === 'checkbox' ? 'change' : 'blur', function () { el.dataset.touched = 1; check(el); });
        el.addEventListener('input', function () { if (el.dataset.touched || el.classList.contains('is-invalid')) check(el); });
    });
    pw.addEventListener('input', function () { if (pw2.dataset.touched) check(pw2); });

    form.addEventListener('submit', function (ev) {
        var bad = Object.keys(RULES).map(function (n) { return form.elements[n]; })
            .filter(function (el) { return el && !check(el); });
        var fe = document.getElementById('formError');
        if (!bad.length) { fe.classList.add('d-none'); return; }
        ev.preventDefault();
        fe.querySelector('span').textContent = 'Sila semak semula maklumat yang ditanda.';
        fe.classList.remove('d-none');
        bad[0].focus();
    });
})();
</script>
</body>
</html>
