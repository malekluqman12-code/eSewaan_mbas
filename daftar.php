<?php
/**
 * Pendaftaran akaun portal Pemilik Premis.
 * Akaun baharu berstatus "Menunggu" sehingga diluluskan oleh Admin
 * (modul Pengurusan Pemilik). Admin tidak mendaftar di sini — Admin dijemput oleh Super Admin.
 */
require_once __DIR__ . '/includes/config.php';

if (current_user()) { header('Location: ' . home_for(user_role())); exit; }

$f = [
    'name' => trim($_POST['name'] ?? ''),
    'ic' => trim($_POST['ic'] ?? ''),
    'phone' => trim($_POST['phone'] ?? ''),
    'email' => trim($_POST['email'] ?? ''),
    'akaun' => strtoupper(trim($_POST['akaun'] ?? '')),
    'biz' => trim($_POST['biz'] ?? ''),
];
$errors = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $icDigits = preg_replace('/\D/', '', $f['ic']);
    $phoneDigits = preg_replace('/\D/', '', $f['phone']);
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    $users = users_load();

    if (mb_strlen($f['name']) < 3) $errors['name'] = 'Sila masukkan nama penuh seperti dalam kad pengenalan.';
    if (!preg_match('/^\d{12}$/', $icDigits)) $errors['ic'] = 'No. kad pengenalan mesti 12 digit (cth: 780512-02-5531).';
    elseif (isset($users[$icDigits])) $errors['ic'] = 'No. kad pengenalan ini telah didaftarkan. Sila log masuk atau hubungi MBAS.';
    if (!preg_match('/^0\d{8,10}$/', $phoneDigits)) $errors['phone'] = 'No. telefon tidak sah (cth: 012-345 6789).';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Alamat e-mel tidak sah.';
    else foreach ($users as $u) if (strcasecmp($u['email'] ?? '', $f['email']) === 0) { $errors['email'] = 'E-mel ini telah didaftarkan.'; break; }
    if (!preg_match('/^AK-\d{6}$/', $f['akaun'])) $errors['akaun'] = 'No. akaun sewaan mesti dalam format AK-123456 (lihat bil atau perjanjian sewaan).';
    if (mb_strlen($f['biz']) < 2) $errors['biz'] = 'Sila masukkan nama perniagaan.';
    if (strlen($p1) < 8 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $errors['password'] = 'Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.';
    elseif ($p1 !== $p2) $errors['password2'] = 'Pengesahan kata laluan tidak sepadan.';
    if (empty($_POST['setuju'])) $errors['setuju'] = 'Sila sahkan maklumat dan persetujuan sebelum mendaftar.';

    if (!$errors) {
        $users[$icDigits] = [
            'role' => 'pemilik', 'name' => $f['name'], 'unit' => $f['biz'],
            'email' => $f['email'], 'phone' => $f['phone'], 'status' => 'Menunggu', 'perms' => [],
            'akaun' => $f['akaun'],
            'ic' => substr($icDigits, 0, 6) . '-' . substr($icDigits, 6, 2) . '-' . substr($icDigits, 8),
            'password' => password_hash($p1, PASSWORD_DEFAULT),
            'created' => date('c'), 'last_login' => null, 'self_registered' => true,
        ];
        users_save($users);
        $done = true;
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
    <link href="assets/css/tema-formal.css?v=9" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body>
<?= lang_switcher('lang-switch-float') ?>
<div class="login-page">

    <section class="login-hero">
        <div class="hero-top">
            <span class="stripe"><i style="background:#F4C542"></i><i style="background:#fff"></i><i style="background:#D92732"></i></span>
            PORTAL RASMI <?= strtoupper(ORG_NAME) ?>
        </div>
        <div class="hero-content">
            <h2>Daftar akaun portal Pemilik Premis.</h2>
            <p>Urus sewaan premis anda secara dalam talian — semak bil, buat pembayaran dan muat turun resit rasmi pada bila-bila masa.</p>
            <div class="hero-features">
                <div><i class="bi bi-1-circle"></i> Isi maklumat diri &amp; no. akaun sewaan</div>
                <div><i class="bi bi-2-circle"></i> MBAS mengesahkan maklumat anda (1–3 hari bekerja)</div>
                <div><i class="bi bi-3-circle"></i> Log masuk menggunakan No. KP &amp; kata laluan</div>
            </div>
        </div>
        <div class="hero-foot">&copy; <?= date('Y') ?> <?= ORG_NAME ?></div>
    </section>

    <section class="login-panel">
        <div class="login-card" style="max-width:520px">
            <div class="login-brand">
                <?= mbas_logo('md') ?>
                <h1>Daftar Akaun <span>Pemilik Premis</span></h1>
                <p>Sistem eSewaan MBAS · <?= ORG_NAME ?></p>
            </div>

        <?php if ($done): ?>
            <div class="login-box text-center text-lg-start">
                <div class="stat-icon mb-3 mx-auto mx-lg-0" style="width:60px;height:60px;font-size:1.6rem;background:#E8F6EF;color:#1E8E5A"><i class="bi bi-check-lg"></i></div>
                <h2 class="h5 fw-bold">Pendaftaran Diterima</h2>
                <p class="text-muted">Terima kasih, <strong><?= e($f['name']) ?></strong>. Permohonan akaun anda sedang <strong>menunggu pengesahan</strong> oleh pihak MBAS dalam tempoh 1–3 hari bekerja.</p>
                <dl class="info-grid p-3 rounded-3 my-4 text-start" style="background:var(--mbas-bg)">
                    <div><dt>ID Log Masuk</dt><dd class="mono text-mbas"><?= e($users[preg_replace('/\D/', '', $f['ic'])]['ic']) ?></dd></div>
                    <div><dt>No. Akaun Sewaan</dt><dd class="mono"><?= e($f['akaun']) ?></dd></div>
                    <div style="grid-column:1/-1"><dt>Status</dt><dd><?= status_badge('Menunggu') ?></dd></div>
                </dl>
                <p class="small text-muted">Anda boleh log masuk selepas akaun diluluskan. Gunakan No. KP sebagai ID pengguna.</p>
                <a href="login.php" class="btn btn-mbas btn-login"><i class="bi bi-box-arrow-in-right"></i> Ke Halaman Log Masuk</a>
            </div>
        <?php else: ?>
            <?php if ($errors): ?>
                <div class="login-error"><i class="bi bi-exclamation-circle-fill"></i> Sila semak semula <?= count($errors) ?> maklumat yang ditanda.</div>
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

                <div class="form-section">Maklumat Sewaan</div>
                <div class="row g-3 mb-1">
                    <div class="col-sm-6">
                        <label class="form-label" for="akaun">No. Akaun Sewaan <span class="req">*</span></label>
                        <input class="form-control mono<?= inv($errors, 'akaun') ?>" id="akaun" name="akaun" value="<?= e($f['akaun']) ?>" placeholder="AK-100312" required>
                        <div class="form-text">Tertera pada bil atau perjanjian sewaan.</div>
                        <?= fld_err($errors, 'akaun') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="biz">Nama Perniagaan <span class="req">*</span></label>
                        <input class="form-control<?= inv($errors, 'biz') ?>" id="biz" name="biz" value="<?= e($f['biz']) ?>" placeholder="cth: Kedai Runcit Pak Mat" required>
                        <?= fld_err($errors, 'biz') ?>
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
                        <div class="pw-meter" id="pwMeter"><i></i><i></i><i></i></div>
                        <?= fld_err($errors, 'password') ?>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="password2">Sahkan Kata Laluan <span class="req">*</span></label>
                        <div class="input-icon">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control<?= inv($errors, 'password2') ?>" id="password2" name="password2" minlength="8" autocomplete="new-password" required>
                        </div>
                        <?= fld_err($errors, 'password2') ?>
                    </div>
                    <div class="col-12"><div class="form-text mt-0">Sekurang-kurangnya 8 aksara, gabungan huruf dan nombor.</div></div>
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
        <?php endif; ?>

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
        var d = ic.value.replace(/\D/g, '').slice(0, 12), o = d.slice(0, 6);
        if (d.length > 6) o += '-' + d.slice(6, 8);
        if (d.length > 8) o += '-' + d.slice(8);
        ic.value = o;
    });
    // No. akaun huruf besar
    var ak = document.getElementById('akaun');
    if (ak) ak.addEventListener('input', function () { ak.value = ak.value.toUpperCase(); });
    // Meter kekuatan kata laluan
    var pw = document.getElementById('password'), m = document.getElementById('pwMeter');
    if (pw) pw.addEventListener('input', function () {
        var v = pw.value, s = 0;
        if (v.length >= 8) s++;
        if (/[A-Za-z]/.test(v) && /\d/.test(v)) s++;
        if (v.length >= 12 || /[^A-Za-z0-9]/.test(v)) s++;
        m.className = 'pw-meter s' + (v ? s : 0);
    });
})();
</script>
</body>
</html>
