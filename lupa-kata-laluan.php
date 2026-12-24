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
    <link href="assets/css/mbas.css?v=10" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=11" rel="stylesheet">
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
            <h2>Set semula kata laluan anda.</h2>
            <p>Kod pengesahan akan dihantar ke e-mel yang didaftarkan dengan akaun eSewaan MBAS anda.</p>
            <div class="hero-features">
                <div><i class="bi bi-1-circle"></i> Masukkan e-mel akaun anda</div>
                <div><i class="bi bi-2-circle"></i> Masukkan kod 6 digit yang diterima melalui e-mel</div>
                <div><i class="bi bi-3-circle"></i> Tetapkan kata laluan baharu &amp; log masuk semula</div>
            </div>
        </div>
        <div class="hero-foot">&copy; <?= date('Y') ?> <?= ORG_NAME ?></div>
    </section>

    <section class="login-panel">
        <div class="login-card" style="max-width:520px">
            <div class="login-brand">
                <?= mbas_logo('lg') ?>
                <h1>Lupa <span>Kata Laluan</span></h1>
                <p>Sistem eSewaan MBAS · <?= ORG_NAME ?></p>
            </div>

        <?php if ($done): ?>
            <div class="login-box text-center text-lg-start">
                <div class="stat-icon mb-3 mx-auto mx-lg-0" style="width:60px;height:60px;font-size:1.6rem;background:#E8F6EF;color:#1E8E5A"><i class="bi bi-check-lg"></i></div>
                <h2 class="h5 fw-bold">Kata Laluan Telah Ditetapkan Semula</h2>
                <p class="text-muted">Sila log masuk menggunakan kata laluan baharu anda.</p>
                <a href="login.php" class="btn btn-mbas btn-login"><i class="bi bi-box-arrow-in-right"></i> Ke Halaman Log Masuk</a>
            </div>
        <?php else: ?>
            <?= flash() ?>
            <?php if ($error): ?><div class="login-error"><i class="bi bi-exclamation-circle-fill"></i> <?= e($error) ?></div><?php endif; ?>

            <?php if (!$rs): ?>
                <form class="login-box" method="post" action="lupa-kata-laluan.php" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="action" value="hantar">
                    <p class="text-muted mb-3">Masukkan alamat e-mel akaun anda. Kod pengesahan 6 digit akan dihantar ke e-mel tersebut.</p>
                    <label class="form-label" for="email">E-mel <span class="req">*</span></label>
                    <input type="email" class="form-control<?= $error ? ' is-invalid' : '' ?>" id="email" name="email" required maxlength="150" autocomplete="email" autofocus value="<?= e($_POST['email'] ?? '') ?>" placeholder="nama@contoh.com">
                    <button type="submit" class="btn btn-mbas btn-login mt-4"><i class="bi bi-envelope"></i> Hantar Kod</button>
                </form>
            <?php else: ?>
                <form class="login-box" method="post" action="lupa-kata-laluan.php" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="action" value="tetap">
                    <p class="text-muted mb-3">Masukkan kod yang dihantar ke <strong class="text-mbas"><?= e(lk_mask($rs['email'])) ?></strong> dan kata laluan baharu anda.</p>
                    <label class="form-label" for="code">Kod Pengesahan <span class="req">*</span></label>
                    <input class="form-control mono text-center" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required placeholder="••••••" style="font-size:1.4rem;letter-spacing:.5em">
                    <div class="form-text">Kod sah selama <?= (int)otp_rules()['ttl'] ?> minit dan hanya boleh digunakan sekali.</div>
                    <label class="form-label mt-3" for="password">Kata Laluan Baharu <span class="req">*</span></label>
                    <input type="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" id="password" name="password" required minlength="8" autocomplete="new-password">
                    <?php if (isset($errors['password'])): ?><div class="invalid-feedback d-block"><?= e($errors['password']) ?></div><?php else: ?><div class="form-text">Minimum 8 aksara, mengandungi huruf dan nombor.</div><?php endif; ?>
                    <label class="form-label mt-3" for="password2">Sahkan Kata Laluan <span class="req">*</span></label>
                    <input type="password" class="form-control<?= isset($errors['password2']) ? ' is-invalid' : '' ?>" id="password2" name="password2" required autocomplete="new-password">
                    <?php if (isset($errors['password2'])): ?><div class="invalid-feedback d-block"><?= e($errors['password2']) ?></div><?php endif; ?>
                    <button type="submit" class="btn btn-mbas btn-login mt-4"><i class="bi bi-shield-check"></i> Tetapkan Kata Laluan</button>
                </form>
                <div class="d-flex justify-content-between align-items-center mt-3">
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

            <p class="login-help"><a href="login.php" class="fw-semibold"><i class="bi bi-arrow-left"></i> Kembali ke Log Masuk</a></p>
        </div>
    </section>
</div>
<script src="assets/js/app.js?v=5"></script>
</body>
</html>
