<?php
/**
 * Lupa Kata Laluan — set semula melalui kod OTP 6 digit ke e-mel (email_otps.purpose = 'reset_password').
 * Langkah: (1) masukkan e-mel → kod dihantar jika akaun aktif wujud (mesej sama untuk semua, elak meneka akaun);
 *          (2) masukkan kod + kata laluan baharu (≥ 8 aksara, huruf & nombor) → password_hash() → audit log.
 * Had hantar semula & cubaan mengikut tetapan OTP (includes/otp.php).
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/otp.php';

if (current_user()) { header('Location: ' . home_for(user_role())); exit; }

$step = isset($_SESSION['reset']) ? 'kod' : 'emel';
$done = isset($_GET['selesai']) && !empty($_SESSION['reset_done']);
if ($done) unset($_SESSION['reset_done']);
$error = ''; $errors = [];
$generic = 'Jika e-mel tersebut berdaftar dengan akaun aktif, kod pengesahan 6 digit telah dihantar. Sila semak peti mel anda.';

if (!$done && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'batal') {
        unset($_SESSION['reset']);
        header('Location: lupa-kata-laluan.php'); exit;
    }
    if ($action === 'hantar') {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Sila masukkan alamat e-mel yang sah.';
        } else {
            $acc = db_row("SELECT u.id, u.name, u.email FROM users u JOIN roles r ON r.id = u.role_id
                            WHERE LOWER(u.email) = ? AND u.status = 'active' AND r.code IN ('admin', 'pemilik')", [$email]);
            $_SESSION['reset'] = ['uid' => $acc ? (int)$acc['id'] : 0, 'email' => $email];
            if ($acc) {
                $r = otp_issue(['uid' => (int)$acc['id'], 'name' => $acc['name'], 'email' => $acc['email']], 'reset_password');
                if (!$r['ok']) { set_flash($r['error'], false); header('Location: lupa-kata-laluan.php'); exit; }
                audit_log('user.password_reset_request', 'users', (int)$acc['id'], null, null, (int)$acc['id']);
            }
            set_flash($generic);
            header('Location: lupa-kata-laluan.php'); exit;
        }
    }
    if ($action === 'semula' && $step === 'kod') {
        $rs = $_SESSION['reset'];
        if ($rs['uid'] && ($acc = db_row("SELECT u.id, u.name, u.email FROM users u JOIN roles r ON r.id = u.role_id
                                  WHERE u.id = ? AND u.status = 'active' AND r.code IN ('admin', 'pemilik')", [$rs['uid']]))) {
            $r = otp_issue(['uid' => (int)$acc['id'], 'name' => $acc['name'], 'email' => $acc['email']], 'reset_password');
            $r['ok'] ? set_flash('Kod baharu telah dihantar ke e-mel anda.') : set_flash($r['error'], false);
        } else {
            set_flash('Kod baharu telah dihantar ke e-mel anda.');
        }
        header('Location: lupa-kata-laluan.php'); exit;
    }
    if ($action === 'tetap' && $step === 'kod') {
        $rs = $_SESSION['reset'];
        $p1 = (string)($_POST['password'] ?? ''); $p2 = (string)($_POST['password2'] ?? '');
        if (strlen($p1) < 8 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $errors['password'] = 'Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.';
        elseif ($p1 !== $p2) $errors['password2'] = 'Pengesahan kata laluan tidak sepadan.';
        if (!$errors) {
            $r = $rs['uid'] ? otp_verify($rs['uid'], $_POST['code'] ?? '', 'reset_password') : ['ok' => false, 'error' => 'Kod tidak sah.'];
            if (!$r['ok']) {
                $error = $r['error'];
            } else {
                db_run('UPDATE users SET password_hash = ? WHERE id = ? AND status = \'active\' AND role_id IN (SELECT id FROM roles WHERE code IN (\'admin\', \'pemilik\'))', [password_hash($p1, PASSWORD_DEFAULT), $rs['uid']]);
                audit_log('user.password_reset', 'users', $rs['uid'], null, null, $rs['uid']);
                unset($_SESSION['reset'], $_SESSION['pw_lock']);
                $_SESSION['reset_done'] = 1;
                header('Location: lupa-kata-laluan.php?selesai=1'); exit;
            }
        }
    }
}
$rs = $_SESSION['reset'] ?? null;
$st = $rs && $rs['uid'] ? otp_status($rs['uid'], 'reset_password') : ['resend_in' => 0, 'resends_left' => 1];
function lk_mask($email)
{
    [$n, $d] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($n, 0, 2) . str_repeat('*', max(3, mb_strlen($n) - 2)) . '@' . $d;
}
?>
<!doctype html>
<html lang="<?= html_lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Kata Laluan | <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/mbas.css?v=13" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=12" rel="stylesheet">
    <link href="assets/css/login.css?v=9" rel="stylesheet">
    <link href="assets/css/daftar.css?v=2" rel="stylesheet">
    <link href="assets/css/lupa.css?v=1" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body class="lgx-body">
<?= lang_switcher('lang-switch-float') ?>
<main class="lgx lgx-reg lgx-lupa">

    <!-- Latar: gambar bangunan MBAS (kabur ringan) + overlay navy — sama seperti login.php & daftar.php -->
    <div class="lgx-bg" aria-hidden="true"></div>
    <svg class="lgx-deco" viewBox="0 0 760 560" preserveAspectRatio="xMinYMin meet" aria-hidden="true" focusable="false">
        <path d="M0,0 H560 C420,40 250,130 150,290 C90,385 40,470 0,560 Z" fill="#1E58B4" fill-opacity=".88"/>
        <path d="M0,0 H330 C230,60 120,170 60,330 C35,400 15,470 0,520 Z" fill="#2F72D0" fill-opacity=".75"/>
        <path d="M560,0 C420,40 250,130 150,290 C90,385 40,470 0,560" fill="none" stroke="#9CC3F2" stroke-opacity=".55" stroke-width="2"/>
    </svg>

    <div class="lgx-wrap">
        <!-- ===================== KIRI: BORANG LUPA KATA LALUAN ===================== -->
        <section class="lgx-card" aria-label="Lupa Kata Laluan">
            <header class="lgx-brand">
                <div class="lgx-logos">
                    <?= mbas_logo('lg', 'lgx-logo-sys') ?>
                    <span class="lgx-logo-sep" aria-hidden="true"></span>
                    <img src="assets/images/logo-rasmi-mbas.png" class="lgx-logo-mbas" width="1280" height="1310" alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
                </div>
                <h1>Lupa <span>Kata Laluan</span></h1>
                <p>Sistem eSewaan MBAS · <?= ORG_NAME ?></p>
            </header>

        <?php if ($done): ?>
            <div class="login-box lgx-done">
                <span class="lgx-done-icon"><i class="bi bi-check-lg"></i></span>
                <h2 class="h5 fw-bold">Kata Laluan Telah Ditetapkan Semula</h2>
                <p>Sila log masuk menggunakan kata laluan baharu anda.</p>
                <a href="login.php" class="lgx-btn"><i class="bi bi-box-arrow-in-right"></i> Ke Halaman Log Masuk</a>
            </div>
        <?php else: ?>
            <?= flash() ?>
            <?php if ($error): ?><div class="lgx-error" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span><?= e($error) ?></span></div><?php endif; ?>

            <?php if (!$rs): ?>
                <form class="login-box" method="post" action="lupa-kata-laluan.php" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="action" value="hantar">
                    <p class="lgx-intro">Masukkan alamat e-mel akaun anda. Kod pengesahan 6 digit akan dihantar ke e-mel tersebut.</p>
                    <label class="form-label" for="email"><i class="bi bi-envelope-fill"></i> E-mel <span class="req">*</span></label>
                    <input type="email" class="form-control<?= $error ? ' is-invalid' : '' ?>" id="email" name="email" required maxlength="150" autocomplete="email" autofocus value="<?= e($_POST['email'] ?? '') ?>" placeholder="nama@contoh.com">
                    <button type="submit" class="lgx-btn mt-4"><i class="bi bi-envelope"></i> Hantar Kod</button>
                </form>
            <?php else: ?>
                <form class="login-box" method="post" action="lupa-kata-laluan.php" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="action" value="tetap">
                    <p class="lgx-intro">Masukkan kod yang dihantar ke <strong class="text-mbas"><?= e(lk_mask($rs['email'])) ?></strong> dan kata laluan baharu anda.</p>
                    <label class="form-label" for="code"><i class="bi bi-key-fill"></i> Kod Pengesahan <span class="req">*</span></label>
                    <input class="form-control mono text-center lgx-otp" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required placeholder="••••••">
                    <div class="form-text">Kod sah selama <?= (int)otp_rules()['ttl'] ?> minit dan hanya boleh digunakan sekali.</div>
                    <label class="form-label mt-3" for="password"><i class="bi bi-lock-fill"></i> Kata Laluan Baharu <span class="req">*</span></label>
                    <div class="lgx-pw">
                        <input type="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" id="password" name="password" required minlength="8" autocomplete="new-password">
                        <button type="button" class="lgx-eye" data-toggle-password="password" aria-label="Papar kata laluan"><i class="bi bi-eye"></i></button>
                    </div>
                    <?php if (isset($errors['password'])): ?><div class="invalid-feedback d-block"><?= e($errors['password']) ?></div><?php else: ?><div class="form-text">Minimum 8 aksara, mengandungi huruf dan nombor.</div><?php endif; ?>
                    <label class="form-label mt-3" for="password2"><i class="bi bi-shield-lock-fill"></i> Sahkan Kata Laluan <span class="req">*</span></label>
                    <div class="lgx-pw">
                        <input type="password" class="form-control<?= isset($errors['password2']) ? ' is-invalid' : '' ?>" id="password2" name="password2" required autocomplete="new-password">
                        <button type="button" class="lgx-eye" data-toggle-password="password2" aria-label="Papar kata laluan"><i class="bi bi-eye"></i></button>
                    </div>
                    <?php if (isset($errors['password2'])): ?><div class="invalid-feedback d-block"><?= e($errors['password2']) ?></div><?php endif; ?>
                    <button type="submit" class="lgx-btn mt-4"><i class="bi bi-shield-check"></i> Tetapkan Kata Laluan</button>
                </form>
                <div class="lgx-otp-actions">
                    <form method="post" action="lupa-kata-laluan.php"><?= csrf_field() ?><input type="hidden" name="action" value="semula">
                        <button type="submit" class="btn btn-link btn-sm fw-semibold p-0"<?= ($st['resend_in'] ?? 0) > 0 || ($st['resends_left'] ?? 1) <= 0 ? ' disabled' : '' ?>>Hantar semula kod</button>
                        <?php if (($st['resend_in'] ?? 0) > 0): ?><span class="small text-muted">(<?= (int)$st['resend_in'] ?>s)</span><?php endif; ?>
                    </form>
                    <form method="post" action="lupa-kata-laluan.php"><?= csrf_field() ?><input type="hidden" name="action" value="batal">
                        <button type="submit" class="btn btn-link btn-sm p-0">Guna e-mel lain</button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>

            <a href="login.php" class="lgx-back"><i class="bi bi-arrow-left"></i> Kembali ke Log Masuk</a>
        </section>

        <!-- ===================== KANAN: MAKLUMAT PROSES ===================== -->
        <section class="lgx-hero" aria-label="Tetapkan Semula Kata Laluan Anda">
            <span class="lgx-portal"><span class="lgx-portal-line" aria-hidden="true"></span> PORTAL RASMI MAJLIS BANDARAYA ALOR SETAR</span>
            <h2>Tetapkan Semula Kata Laluan Anda</h2>
            <span class="lgx-bar" aria-hidden="true"></span>
            <p>Kod pengesahan akan dihantar ke e-mel yang didaftarkan dengan akaun eSewaan MBAS anda.</p>
            <ol class="lgx-steps">
                <li><span class="lgx-step-no">01</span><span class="lgx-step-ic"><i class="bi bi-envelope-at"></i></span> Masukkan alamat e-mel berdaftar</li>
                <li><span class="lgx-step-no">02</span><span class="lgx-step-ic"><i class="bi bi-123"></i></span> Masukkan kod OTP 6 digit</li>
                <li><span class="lgx-step-no">03</span><span class="lgx-step-ic"><i class="bi bi-shield-lock"></i></span> Tetapkan kata laluan baharu</li>
            </ol>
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
</body>
</html>
