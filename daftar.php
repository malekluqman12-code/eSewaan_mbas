<?php
/**
 * Pendaftaran akaun Pemohon (pangkalan data + OTP e-mel).
 *
 * Aliran:
 *   1. Pemilik isi borang -> akaun dicipta dengan status `pending_otp`
 *      (BELUM berdaftar: tidak boleh log masuk, tidak dipaparkan kepada Admin).
 *   2. Kod OTP 6 digit dihantar ke e-mel -> halaman sahkan-otp.php.
 *   3. Selepas OTP disahkan -> status `active` serta-merta (Pemohon boleh terus log masuk).
 * Admin MBAS tidak mendaftar di sini — akaun Admin diwujudkan oleh pihak pentadbiran MBAS.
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
    <title>Daftar Akaun Pemohon | <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/mbas.css?v=13" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=12" rel="stylesheet">
    <link href="assets/css/login.css?v=9" rel="stylesheet">
    <link href="assets/css/daftar.css?v=2" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body class="lgx-body">
<?= lang_switcher('lang-switch-float') ?>
<main class="lgx lgx-reg">

    <!-- Latar: gambar bangunan MBAS (kabur ringan) + overlay navy — sama seperti login.php -->
    <div class="lgx-bg" aria-hidden="true"></div>
    <svg class="lgx-deco" viewBox="0 0 760 560" preserveAspectRatio="xMinYMin meet" aria-hidden="true" focusable="false">
        <path d="M0,0 H560 C420,40 250,130 150,290 C90,385 40,470 0,560 Z" fill="#1E58B4" fill-opacity=".88"/>
        <path d="M0,0 H330 C230,60 120,170 60,330 C35,400 15,470 0,520 Z" fill="#2F72D0" fill-opacity=".75"/>
        <path d="M560,0 C420,40 250,130 150,290 C90,385 40,470 0,560" fill="none" stroke="#9CC3F2" stroke-opacity=".55" stroke-width="2"/>
    </svg>

    <div class="lgx-wrap">
        <!-- ===================== KIRI: BORANG PENDAFTARAN ===================== -->
        <section class="lgx-card" aria-label="Daftar Akaun Pemohon">
            <header class="lgx-brand">
                <div class="lgx-logos">
                    <?= mbas_logo('lg', 'lgx-logo-sys') ?>
                    <span class="lgx-logo-sep" aria-hidden="true"></span>
                    <img src="assets/images/logo-rasmi-mbas.png" class="lgx-logo-mbas" width="1280" height="1310" alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
                </div>
                <h1>Daftar Akaun <span>Pemohon</span></h1>
                <p>Sistem eSewaan MBAS · <?= ORG_NAME ?></p>
            </header>

            <?php if ($errors): ?>
                <div class="lgx-error" id="formError"><i class="bi bi-exclamation-circle-fill"></i> <span>Sila semak semula <?= count($errors) ?> maklumat yang ditanda.</span></div>
            <?php else: ?>
                <div class="lgx-error d-none" id="formError" role="alert"><i class="bi bi-exclamation-circle-fill"></i> <span></span></div>
            <?php endif; ?>

            <form class="login-box lgx-regform" method="post" action="daftar.php" novalidate>
                <?= csrf_field() ?>
                <div class="form-section">Maklumat Pemohon</div>
                <div class="row g-3 mb-1">
                    <div class="col-12">
                        <label class="form-label" for="name"><i class="bi bi-person-fill"></i> Nama Penuh <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'name') ?>" id="name" name="name" value="<?= e($f['name']) ?>" placeholder="Seperti dalam kad pengenalan" autocomplete="name" required>
                        <?= fld_err($errors, 'name') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="ic"><i class="bi bi-person-vcard-fill"></i> No. Kad Pengenalan <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'ic') ?>" id="ic" name="ic" value="<?= e($f['ic']) ?>" placeholder="780512-02-5531" inputmode="numeric" maxlength="14" required>
                        <?= fld_err($errors, 'ic') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="phone"><i class="bi bi-telephone-fill"></i> No. Telefon <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'phone') ?>" id="phone" name="phone" value="<?= e($f['phone']) ?>" placeholder="012-345 6789" inputmode="tel" autocomplete="tel" required>
                        <?= fld_err($errors, 'phone') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="email"><i class="bi bi-envelope-fill"></i> E-mel <span class="req">*</span></label>
                        <input type="email" class="form-control<?= inv($errors, 'email') ?>" id="email" name="email" value="<?= e($f['email']) ?>" placeholder="nama@contoh.com" autocomplete="email" required>
                        <?= fld_err($errors, 'email') ?>
                    </div>
                </div>

                <div class="form-section">Kata Laluan</div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="password"><i class="bi bi-lock-fill"></i> Kata Laluan <span class="req">*</span></label>
                        <div class="lgx-pw">
                            <input type="password" class="form-control<?= inv($errors, 'password') ?>" id="password" name="password" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="lgx-eye" data-toggle-password="password" aria-label="Papar kata laluan"><i class="bi bi-eye"></i></button>
                        </div>
                        <div class="pw-meter" id="pwMeter" aria-hidden="true"><i></i><i></i><i></i></div>
                        <div class="pw-strength" id="pwStrength" aria-live="polite"><span>Kekuatan kata laluan:</span> <strong>—</strong></div>
                        <?= fld_err($errors, 'password') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="password2"><i class="bi bi-shield-lock-fill"></i> Sahkan Kata Laluan <span class="req">*</span></label>
                        <div class="lgx-pw">
                            <input type="password" class="form-control<?= inv($errors, 'password2') ?>" id="password2" name="password2" minlength="8" autocomplete="new-password" required>
                            <button type="button" class="lgx-eye" data-toggle-password="password2" aria-label="Papar kata laluan"><i class="bi bi-eye"></i></button>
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
                        Saya mengesahkan maklumat di atas adalah benar dan bersetuju maklumat peribadi saya digunakan oleh <?= ORG_NAME ?> bagi tujuan permohonan sewaan Rumah Kedai.
                    </label>
                    <?= fld_err($errors, 'setuju') ?>
                </div>

                <button type="submit" class="lgx-btn"><i class="bi bi-person-plus"></i> Daftar Akaun</button>
            </form>

            <div class="lgx-register">
                <span class="lgx-register-icon"><i class="bi bi-box-arrow-in-right"></i></span>
                <div class="lgx-register-text">
                    <strong>Sudah mempunyai akaun?</strong>
                    <a href="login.php" class="lgx-btn-outline"><i class="bi bi-box-arrow-in-right"></i> Log masuk di sini</a>
                </div>
            </div>
            <p class="lgx-help">Pendaftaran ini untuk <strong>Pemohon</strong> sahaja. Akaun Admin MBAS diwujudkan oleh pihak pentadbiran MBAS.</p>
        </section>

        <!-- ===================== KANAN: MAKLUMAT PENDAFTARAN ===================== -->
        <section class="lgx-hero" aria-label="Maklumat Pendaftaran Akaun">
            <h2>Daftar Akaun Pemohon</h2>
            <span class="lgx-bar" aria-hidden="true"></span>
            <p>Cari lot Rumah Kedai MBAS, hantar permohonan sewaan dan semak status permohonan anda secara dalam talian.</p>
            <ol class="lgx-steps">
                <li><span class="lgx-step-no">1</span><span class="lgx-step-ic"><i class="bi bi-envelope-check"></i></span> Isi maklumat diri &amp; sahkan e-mel dengan kod OTP</li>
                <li><span class="lgx-step-no">2</span><span class="lgx-step-ic"><i class="bi bi-person-check"></i></span> Akaun diaktifkan serta-merta selepas e-mel disahkan</li>
                <li><span class="lgx-step-no">3</span><span class="lgx-step-ic"><i class="bi bi-shop"></i></span> Log masuk &amp; buat permohonan sewaan Rumah Kedai</li>
            </ol>
            <p class="lgx-note"><i class="bi bi-shield-check"></i> Kod pengesahan (OTP) dihantar ke alamat e-mel yang anda daftarkan.</p>
        </section>
    </div>

    <!-- ===================== BAWAH: GELOMBANG BIRU & NAMA MBAS ===================== -->
    <footer class="lgx-foot">
        <svg class="lgx-waves" viewBox="0 0 1600 220" preserveAspectRatio="none" aria-hidden="true" focusable="false">
            <path d="M0,118 C360,96 760,150 1080,136 C1300,126 1460,76 1600,8 L1600,220 L0,220 Z" fill="#0E2F6B"/>
            <path d="M0,150 C380,128 780,182 1100,166 C1320,154 1480,104 1600,40 L1600,220 L0,220 Z" fill="#0A2450"/>
            <path d="M720,214 C1060,200 1340,150 1600,52" fill="none" stroke="#7FB2EE" stroke-opacity=".75" stroke-width="3"/>
            <path d="M900,220 C1180,206 1420,160 1600,92" fill="none" stroke="#FFFFFF" stroke-opacity=".85" stroke-width="4"/>
            <path d="M1080,136 C1300,126 1460,76 1600,8" fill="none" stroke="#4C8FE0" stroke-opacity=".7" stroke-width="2"/>
        </svg>
        <div class="lgx-foot-in">
            <div class="lgx-org">
                <img src="assets/images/logo-rasmi-mbas.png" width="1280" height="1310" alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
                <div><strong><?= ORG_NAME ?></strong><span><?= e(t('Sistem eSewaan Rumah Kedai')) ?> &middot; &copy; <?= date('Y') ?></span></div>
            </div>
        </div>
    </footer>
</main>
<script src="assets/js/app.js?v=5"></script>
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
