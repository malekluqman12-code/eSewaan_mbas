<?php
require_once __DIR__ . '/includes/config.php';

// Sudah log masuk -> terus ke halaman utama peranan
if (current_user()) { header('Location: ' . home_for(user_role())); exit; }

$error = '';
$jenis = $_POST['jenis'] ?? 'staf';
$username = trim($_POST['username'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Staf: ID pengguna atau e-mel. Pemilik: e-mel (atau No. KP).
    $acc = user_for_login($username);
    $isOwnerAcc = $acc && $acc['role'] === 'pemilik';

    if (!$acc || empty($acc['password_hash']) || !password_verify((string)($_POST['password'] ?? ''), $acc['password_hash'])) {
        $error = 'ID pengguna atau kata laluan tidak sah.';
    } elseif ($acc['status'] === 'pending_otp') {
        // Kata laluan betul tetapi e-mel belum disahkan -> terus ke halaman OTP
        $_SESSION['otp_uid'] = (int)$acc['id'];
        header('Location: sahkan-otp.php');
        exit;
    } elseif ($acc['status'] !== 'active') {
        $error = [
            'invited'          => 'Akaun ini belum diaktifkan. Sila gunakan pautan jemputan untuk menetapkan kata laluan.',
            'pending_approval' => 'Pendaftaran anda sedang menunggu pengesahan pihak MBAS (1–3 hari bekerja).',
            'rejected'         => 'Pendaftaran anda tidak diluluskan. Sila hubungi kaunter MBAS untuk maklumat lanjut.',
        ][$acc['status']] ?? ($isOwnerAcc
            ? 'Akaun ini telah dinyahaktifkan. Sila hubungi kaunter MBAS.'
            : 'Akaun ini telah dinyahaktifkan. Sila hubungi Super Admin.');
    } elseif (($jenis === 'pemilik') !== $isOwnerAcc) {
        $error = $isOwnerAcc
            ? 'Akaun ini ialah akaun Pemilik Premis. Sila pilih tab "Pemilik Premis".'
            : 'Akaun ini ialah akaun pentadbir MBAS. Sila pilih tab "Pentadbir MBAS".';
    } else {
        login_user($acc['id']);
        header('Location: ' . home_for($acc['role']));
        exit;
    }
}
?>
<!doctype html>
<html lang="<?= html_lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t('Log Masuk')) ?> | <?= APP_NAME ?></title>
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
            <img src="assets/images/logo-rasmi-mbas.png" class="hero-crest" width="1280" height="1310"
                 alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
        </div>

        <div class="hero-content">
            <h2><?= e(t('Pengurusan sewaan premis yang telus, cekap dan teratur.')) ?></h2>
            <p><?= e(t('Sistem eSewaan MBAS memudahkan kakitangan Majlis dan pemilik premis menguruskan sewaan, pembayaran bulanan serta tunggakan di satu platform.')) ?></p>
            <div class="hero-features">
                <div><i class="bi bi-shop"></i> <?= e(t('Semak maklumat premis & bil bulanan')) ?></div>
                <div><i class="bi bi-credit-card"></i> <?= e(t('Bayar sewa & muat naik bukti pembayaran')) ?></div>
                <div><i class="bi bi-receipt"></i> <?= e(t('Resit rasmi & sejarah pembayaran')) ?></div>
            </div>
        </div>

        <div class="hero-foot">&copy; <?= date('Y') ?> <?= ORG_NAME ?></div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <div class="login-brand">
                <?= mbas_logo('lg') ?>
                <h1>SISTEM <span>eSEWAAN</span> MBAS</h1>
                <p><?= ORG_NAME ?></p>
            </div>

            <form class="login-box" method="post" action="login.php" autocomplete="on">
                <div class="login-role" role="radiogroup" aria-label="<?= e(t('Jenis pengguna')) ?>">
                    <input type="radio" name="jenis" id="r-staf" value="staf" <?= $jenis !== 'pemilik' ? 'checked' : '' ?>>
                    <label for="r-staf"><i class="bi bi-shield-check"></i> <?= e(t('Pentadbir MBAS')) ?></label>
                    <input type="radio" name="jenis" id="r-pemilik" value="pemilik" <?= $jenis === 'pemilik' ? 'checked' : '' ?>>
                    <label for="r-pemilik"><i class="bi bi-shop"></i> <?= e(t('Pemilik Premis')) ?></label>
                </div>

                <?php if ($error): ?>
                    <div class="login-error"><i class="bi bi-exclamation-circle-fill"></i><?= e(t($error)) ?></div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="username" id="username-label"><?= e(t($jenis === 'pemilik' ? 'E-mel' : 'ID Pengguna')) ?></label>
                    <div class="input-icon">
                        <i class="bi bi-person"></i>
                        <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>"
                               placeholder="<?= e(t($jenis === 'pemilik' ? 'nama@contoh.com' : 'Masukkan ID pengguna')) ?>" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password"><?= e(t('Kata Laluan')) ?></label>
                    <div class="input-icon">
                        <i class="bi bi-lock"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="<?= e(t('Masukkan kata laluan')) ?>" required>
                        <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="<?= e(t('Papar kata laluan')) ?>"><i class="bi bi-eye"></i></button>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="ingat">
                        <label class="form-check-label small" for="ingat"><?= e(t('Ingat saya')) ?></label>
                    </div>
                    <a href="lupa-kata-laluan.php" class="small fw-semibold"><?= e(t('Lupa kata laluan?')) ?></a>
                </div>

                <button type="submit" class="btn btn-mbas btn-login"><i class="bi bi-box-arrow-in-right"></i> <?= e(t('Log Masuk')) ?></button>
            </form>

            <a href="daftar.php" class="register-cta">
                <span class="stat-icon"><i class="bi bi-person-plus"></i></span>
                <span><strong><?= e(t('Pemilik premis baharu?')) ?></strong><?= e(t('Daftar akaun portal untuk bayar sewa & semak bil dalam talian.')) ?></span>
                <i class="bi bi-arrow-right"></i>
            </a>

            <!-- Akaun demo (data contoh pangkalan data): buang bahagian ini sebelum sistem digunakan secara sebenar -->
            <div class="demo-box">
                <div class="demo-title"><i class="bi bi-info-circle"></i> <?= e(t('Akaun Demo')) ?></div>
                <table>
                    <tr><td><?= e(t('Super Admin')) ?></td><td><code>superadmin</code> / <code>super123</code> <button type="button" class="demo-fill" data-demo="staf|superadmin|super123"><?= e(t('Isi')) ?></button></td></tr>
                    <tr><td><?= e(t('Admin MBAS')) ?></td><td><code>admin</code> / <code>admin123</code> <button type="button" class="demo-fill" data-demo="staf|admin|admin123"><?= e(t('Isi')) ?></button></td></tr>
                    <tr><td><?= e(t('Pemilik Premis')) ?></td><td><code>ahmad@contoh.mbas</code> / <code>pemilik123</code> <button type="button" class="demo-fill" data-demo="pemilik|ahmad@contoh.mbas|pemilik123"><?= e(t('Isi')) ?></button></td></tr>
                </table>
            </div>

            <p class="login-help"><?= e(t('Masalah log masuk? Hubungi Unit Teknologi Maklumat MBAS.')) ?></p>
        </div>
    </section>
</div>
<script src="assets/js/app.js?v=5"></script>
<script>
(function () {
    var label = document.getElementById('username-label'), input = document.getElementById('username');
    function sync() {
        var owner = document.getElementById('r-pemilik').checked;
        label.textContent = owner ? <?= json_encode(t('E-mel')) ?> : <?= json_encode(t('ID Pengguna')) ?>;
        input.placeholder = owner ? <?= json_encode(t('nama@contoh.com')) ?> : <?= json_encode(t('Masukkan ID pengguna')) ?>;
    }
    document.querySelectorAll('input[name=jenis]').forEach(function (r) { r.addEventListener('change', sync); });
    document.querySelectorAll('[data-demo]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = b.getAttribute('data-demo').split('|');
            document.getElementById(d[0] === 'pemilik' ? 'r-pemilik' : 'r-staf').checked = true;
            input.value = d[1]; document.getElementById('password').value = d[2]; sync();
        });
    });
})();
</script>
</body>
</html>
