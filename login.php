<?php
require_once __DIR__ . '/includes/config.php';

// Sudah log masuk -> terus ke halaman utama peranan
if (current_user()) { header('Location: ' . home_for(user_role())); exit; }

$error = '';
// Mesej apabila sesi ditamatkan (cth. akaun tidak aktif / peranan tidak lagi digunakan) — dipapar dalam kotak ralat sedia ada
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($_SESSION['flash'])) {
    $error = strip_tags((string)$_SESSION['flash']);
    unset($_SESSION['flash'], $_SESSION['flash_type']);
}
$username = trim($_POST['username'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Satu borang untuk semua: ID pengguna, e-mel atau No. KP. Peranan dikenal pasti daripada rekod akaun.
    $acc = user_for_login($username);
    $isOwnerAcc = $acc && $acc['role'] === 'pemilik';

    if (!$acc || empty($acc['password_hash']) || !password_verify((string)($_POST['password'] ?? ''), $acc['password_hash'])) {
        $error = 'ID pengguna atau kata laluan tidak sah.';
    } elseif (!peranan_dibenarkan($acc['role'])) {
        // Peranan Super Admin tidak lagi digunakan: akaun dikekalkan tetapi tidak boleh log masuk
        audit_log('login.blocked_role', 'users', (int)$acc['id'], null, ['role' => $acc['role']], (int)$acc['id']);
        $error = 'Akaun ini tidak lagi dibenarkan log masuk. Sistem eSewaan MBAS hanya untuk Admin MBAS dan Pemohon.';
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
            : 'Akaun ini telah dinyahaktifkan. Sila hubungi pihak pentadbiran MBAS.');
    } elseif (!login_user($acc['id'])) {
        $error = 'Akaun ini tidak lagi dibenarkan log masuk. Sistem eSewaan MBAS hanya untuk Admin MBAS dan Pemohon.';
    } else {
        header('Location: ' . home_for($acc['role']));   // pemilik -> portal.php, admin -> dashboard.php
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
    <link href="assets/css/mbas.css?v=13" rel="stylesheet">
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
            <h2><?= e(t('Permohonan sewaan Rumah Kedai MBAS dengan lebih mudah dan sistematik.')) ?></h2>
            <p><?= e(t('Sistem eSewaan MBAS memudahkan pemohon mencari lot Rumah Kedai kosong, mengisi borang permohonan, memuat naik dokumen sokongan dan menyemak status permohonan secara dalam talian.')) ?></p>
            <div class="hero-features">
                <div><i class="bi bi-search"></i> <?= e(t('Cari dan pilih lot Rumah Kedai kosong')) ?></div>
                <div><i class="bi bi-file-earmark-arrow-up"></i> <?= e(t('Hantar permohonan serta dokumen sokongan')) ?></div>
                <div><i class="bi bi-clipboard-check"></i> <?= e(t('Semak status dan keputusan permohonan')) ?></div>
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
                <?php if ($error): ?>
                    <div class="login-error"><i class="bi bi-exclamation-circle-fill"></i><?= e(t($error)) ?></div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="username"><?= e(t('ID Pengguna')) ?></label>
                    <div class="input-icon">
                        <i class="bi bi-person"></i>
                        <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>"
                               placeholder="<?= e(t('Masukkan ID pengguna atau e-mel')) ?>" autocomplete="username" required>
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

            <div class="register-cta">
                <span class="stat-icon"><i class="bi bi-person-plus"></i></span>
                <span class="register-cta-text"><strong><?= e(t('Pemohon baharu?')) ?></strong><?= e(t('Belum mempunyai akaun? Daftar akaun untuk membuat permohonan sewaan Rumah Kedai MBAS.')) ?></span>
                <a href="daftar.php" class="btn btn-outline-mbas btn-sm"><i class="bi bi-person-plus"></i> <?= e(t('Daftar Akaun')) ?></a>
            </div>

            <!-- Akaun demo (data contoh pangkalan data): buang bahagian ini sebelum sistem digunakan secara sebenar -->
            <div class="demo-box">
                <div class="demo-title"><i class="bi bi-info-circle"></i> <?= e(t('Akaun Demo')) ?></div>
                <table>
                    <tr><td><?= e(t('Admin MBAS')) ?></td><td><code>admin</code> <button type="button" class="demo-fill" data-demo="admin|admin123"><?= e(t('Isi')) ?></button></td></tr>
                    <tr><td><?= e(t('Pemohon')) ?></td><td><code>ahmad@contoh.mbas</code> <button type="button" class="demo-fill" data-demo="ahmad@contoh.mbas|pemilik123"><?= e(t('Isi')) ?></button></td></tr>
                </table>
                <div class="demo-note"><?= e(t('Klik "Isi" untuk mengisi ID pengguna dan kata laluan demo secara automatik.')) ?></div>
            </div>

            <p class="login-help"><?= e(t('Masalah log masuk? Hubungi Unit Teknologi Maklumat MBAS.')) ?></p>
        </div>
    </section>
</div>
<script src="assets/js/app.js?v=5"></script>
<script>
(function () {
    var input = document.getElementById('username');
    document.querySelectorAll('[data-demo]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = b.getAttribute('data-demo').split('|');
            input.value = d[0]; document.getElementById('password').value = d[1];
        });
    });
})();
</script>
</body>
</html>
