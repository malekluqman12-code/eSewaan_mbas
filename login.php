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

    if (!csrf_valid()) {
        // Token CSRF tiada / salah / borang lama: tidak diproses dan tidak dikira sebagai percubaan gagal
        $error = 'Sesi borang log masuk telah tamat. Sila cuba log masuk semula.';
    } elseif ($username !== '' && ($minit = login_baki_sekatan($username, $acc))) {
        // Had percubaan (pelayan): kata laluan tidak disemak langsung semasa sekatan
        $error = login_mesej_sekatan($minit);
    } elseif (!$acc || empty($acc['password_hash']) || !password_verify((string)($_POST['password'] ?? ''), $acc['password_hash'])) {
        if ($username !== '') login_catat_gagal($username, $acc);
        $minit = $username !== '' ? login_baki_sekatan($username, $acc) : 0;
        $error = $minit ? login_mesej_sekatan($minit) : 'ID pengguna atau kata laluan tidak sah.';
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
    <link href="assets/css/tema-formal.css?v=12" rel="stylesheet">
    <link href="assets/css/login.css?v=9" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body class="lgx-body">
<?= lang_switcher('lang-switch-float') ?>
<main class="lgx">

    <!-- Latar: gambar sebenar bangunan MBAS + lapisan navy + hiasan lengkung biru -->
    <div class="lgx-bg" aria-hidden="true"></div>
    <svg class="lgx-deco" viewBox="0 0 760 560" preserveAspectRatio="xMinYMin meet" aria-hidden="true" focusable="false">
        <path d="M0,0 H560 C420,40 250,130 150,290 C90,385 40,470 0,560 Z" fill="#1E58B4" fill-opacity=".88"/>
        <path d="M0,0 H330 C230,60 120,170 60,330 C35,400 15,470 0,520 Z" fill="#2F72D0" fill-opacity=".75"/>
        <path d="M560,0 C420,40 250,130 150,290 C90,385 40,470 0,560" fill="none" stroke="#9CC3F2" stroke-opacity=".55" stroke-width="2"/>
    </svg>

    <div class="lgx-wrap">
        <!-- ===================== KIRI: PANEL LOG MASUK ===================== -->
        <section class="lgx-card" aria-label="<?= e(t('Log Masuk')) ?>">
            <header class="lgx-brand">
                <div class="lgx-logos">
                    <?= mbas_logo('lg', 'lgx-logo-sys') ?>
                    <span class="lgx-logo-sep" aria-hidden="true"></span>
                    <img src="assets/images/logo-rasmi-mbas.png" class="lgx-logo-mbas" width="1280" height="1310" alt="<?= e(t('Logo rasmi')) ?> <?= ORG_NAME ?>">
                </div>
                <h1>SISTEM <span>eSEWAAN</span> MBAS</h1>
                <p><?= ORG_NAME ?></p>
            </header>

            <form class="lgx-form" method="post" action="login.php" autocomplete="on">
                <?= csrf_field() ?>
                <?php if ($error): ?>
                    <div class="lgx-error" role="alert"><i class="bi bi-exclamation-circle-fill"></i><span><?= e(t($error)) ?></span></div>
                <?php endif; ?>

                <div class="lgx-field">
                    <label for="username"><i class="bi bi-person-fill"></i> <?= e(t('ID Pengguna')) ?></label>
                    <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>"
                           placeholder="<?= e(t('Masukkan ID pengguna atau e-mel')) ?>" autocomplete="username" required>
                </div>

                <div class="lgx-field">
                    <label for="password"><i class="bi bi-lock-fill"></i> <?= e(t('Kata Laluan')) ?></label>
                    <div class="lgx-pw">
                        <input type="password" class="form-control" id="password" name="password" placeholder="<?= e(t('Masukkan kata laluan')) ?>" autocomplete="current-password" required>
                        <button type="button" class="lgx-eye" data-toggle-password="password" aria-label="<?= e(t('Papar kata laluan')) ?>"><i class="bi bi-eye"></i></button>
                    </div>
                </div>

                <div class="lgx-row">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="ingat">
                        <label class="form-check-label" for="ingat"><?= e(t('Ingat saya')) ?></label>
                    </div>
                    <a href="lupa-kata-laluan.php"><?= e(t('Lupa kata laluan?')) ?></a>
                </div>

                <button type="submit" class="lgx-btn"><i class="bi bi-box-arrow-in-right"></i> <?= e(t('Log Masuk')) ?></button>
            </form>

            <div class="lgx-register">
                <span class="lgx-register-icon"><i class="bi bi-person-fill-add"></i></span>
                <div class="lgx-register-text">
                    <strong><?= e(t('Pemohon baharu?')) ?></strong>
                    <span><?= e(t('Belum mempunyai akaun? Daftar akaun untuk membuat permohonan sewaan Rumah Kedai MBAS.')) ?></span>
                    <a href="daftar.php" class="lgx-btn-outline"><i class="bi bi-person-plus"></i> <?= e(t('Daftar Akaun')) ?></a>
                </div>
            </div>
            <p class="lgx-help"><i class="bi bi-headset"></i> <?= e(t('Masalah log masuk? Hubungi Unit Teknologi Maklumat MBAS.')) ?></p>
        </section>

        <!-- ===================== KANAN: MAKLUMAT SISTEM ===================== -->
        <section class="lgx-hero" aria-label="<?= e(t('Maklumat Sistem eSewaan MBAS')) ?>">
            <h2><?= e(t('Permohonan sewaan Rumah Kedai MBAS dengan lebih')) ?> <em><?= e(t('mudah dan sistematik.')) ?></em></h2>
            <span class="lgx-bar" aria-hidden="true"></span>
            <p><?= e(t('Sistem eSewaan MBAS memudahkan pemohon mencari lot Rumah Kedai kosong, mengisi borang permohonan, memuat naik dokumen sokongan dan menyemak status permohonan secara dalam talian.')) ?></p>
            <ul class="lgx-points">
                <li><i class="bi bi-search"></i> <?= e(t('Cari dan pilih lot Rumah Kedai kosong')) ?></li>
                <li><i class="bi bi-file-earmark-text"></i> <?= e(t('Hantar permohonan serta dokumen sokongan')) ?></li>
            </ul>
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
