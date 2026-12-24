<?php
/**
 * Terima jemputan admin: sahkan token & tetapkan kata laluan.
 */
require_once __DIR__ . '/includes/config.php';

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$acc = null;
$inv = null;
if (preg_match('/^[a-f0-9]{48}$/', $token)) {
    // Token disimpan sebagai hash SHA-256 dalam jadual user_invitations
    $inv = db_row("SELECT i.id, i.user_id, i.expires_at, (i.expires_at < NOW()) AS expired FROM user_invitations i
                     JOIN users u ON u.id = i.user_id
                    WHERE i.token_hash = ? AND i.used_at IS NULL AND u.status = 'invited'", [hash('sha256', $token)]);
    $acc = $inv ? user_by_id($inv['user_id']) : null;
if ($acc && $acc['role'] !== 'admin') $acc = null;   // jemputan hanya untuk Admin MBAS (Super Admin tidak lagi digunakan)
}
$uid = $acc ? $acc['id'] : null;   // ID pengguna (dipaparkan pada halaman)
$expired = $acc && (int)$inv['expired'] === 1;   // dibandingkan dalam MySQL (zon waktu sama)
$errors = [];
$done = false;

if ($acc && !$expired && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    if (strlen($p1) < 8) $errors[] = 'Kata laluan mesti sekurang-kurangnya 8 aksara.';
    if (!preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $errors[] = 'Kata laluan mesti mengandungi huruf dan nombor.';
    if ($p1 !== $p2) $errors[] = 'Pengesahan kata laluan tidak sepadan.';
    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        db_run("UPDATE users SET password_hash = ?, status = 'active', email_verified_at = NOW() WHERE id = ? AND status = 'invited'",
               [password_hash($p1, PASSWORD_DEFAULT), $acc['uid']]);
        db_run('UPDATE user_invitations SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$acc['uid']]);
        $pdo->commit();
        audit_log('admin.activate', 'users', $acc['uid'], ['status' => 'invited'], ['status' => 'active'], $acc['uid']);
        require_once __DIR__ . '/includes/notif.php';
        notif_admin_activity('admin_activated', 'Akaun Admin diaktifkan', $acc['name'] . ' (' . $acc['id'] . ') telah mengaktifkan akaun Admin MBAS.', $acc['uid']);
        $done = true;
    }
}
?>
<!doctype html>
<html lang="<?= html_lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aktifkan Akaun | <?= APP_NAME ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/mbas.css?v=10" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=9" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body>
<?= lang_switcher('lang-switch-float') ?>
<div class="login-panel">
    <div class="login-card" style="max-width:460px">
        <div class="login-brand">
            <?= mbas_logo('lg') ?>
            <h1>SISTEM <span>eSEWAAN</span> MBAS</h1>
            <p><?= ORG_NAME ?></p>
        </div>

        <div class="login-box">
        <?php if ($done): ?>
            <div class="text-center">
                <div class="stat-icon mx-auto mb-3" style="width:60px;height:60px;font-size:1.6rem;background:#E6F5EE;color:#1E8E5A"><i class="bi bi-check-lg"></i></div>
                <h2 class="h5 fw-bold">Akaun Diaktifkan</h2>
                <p class="text-muted small">Anda kini boleh log masuk menggunakan ID pengguna <strong class="mono text-mbas"><?= e($uid) ?></strong> dan kata laluan yang baru ditetapkan.</p>
                <a href="login.php" class="btn btn-mbas btn-login"><i class="bi bi-box-arrow-in-right"></i> Log Masuk</a>
            </div>
        <?php elseif (!$acc || $expired): ?>
            <div class="text-center">
                <div class="stat-icon mx-auto mb-3" style="width:60px;height:60px;font-size:1.6rem;background:#FDECEE;color:#D92732"><i class="bi bi-link-45deg"></i></div>
                <h2 class="h5 fw-bold"><?= $expired ? 'Pautan Jemputan Tamat Tempoh' : 'Pautan Jemputan Tidak Sah' ?></h2>
                <p class="text-muted small mb-4"><?= $expired ? 'Pautan ini telah melebihi tempoh ' . INVITE_DAYS . ' hari.' : 'Pautan ini tidak sah atau telah digunakan.' ?> Sila hubungi pihak pentadbiran MBAS untuk pautan jemputan baharu.</p>
                <a href="login.php" class="btn btn-light-mbas w-100">Ke Halaman Log Masuk</a>
            </div>
        <?php else: ?>
            <h2 class="h5 fw-bold mb-1">Aktifkan Akaun Admin</h2>
            <p class="small text-muted mb-4">Anda telah dijemput sebagai <strong>Admin MBAS</strong>. Tetapkan kata laluan untuk mengaktifkan akaun.</p>

            <dl class="info-grid mb-4 p-3 rounded-3" style="background:var(--mbas-bg)">
                <div><dt>Nama</dt><dd><?= e($acc['name']) ?></dd></div>
                <div><dt>ID Pengguna</dt><dd class="mono text-mbas"><?= e($uid) ?></dd></div>
                <div style="grid-column:1/-1"><dt>Modul Dibenarkan</dt><dd class="perm-chips mt-1">
                    <?php foreach ($acc['perms'] as $p): ?><span class="perm-chip"><i class="bi <?= $MODULES[$p][1] ?>"></i><?= e($MODULES[$p][0]) ?></span><?php endforeach; ?>
                </dd></div>
            </dl>

            <?php if ($errors): ?>
                <div class="login-error" style="align-items:flex-start"><i class="bi bi-exclamation-circle-fill"></i><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
            <?php endif; ?>

            <form method="post">
                <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="mb-3">
                    <label class="form-label" for="password">Kata Laluan Baharu</label>
                    <div class="input-icon"><i class="bi bi-lock"></i>
                        <input type="password" class="form-control" id="password" name="password" required minlength="8" placeholder="Sekurang-kurangnya 8 aksara">
                        <button type="button" class="pw-toggle" data-toggle-password="password"><i class="bi bi-eye"></i></button></div>
                    <div class="form-text">Gabungan huruf dan nombor.</div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password2">Sahkan Kata Laluan</label>
                    <div class="input-icon"><i class="bi bi-lock"></i>
                        <input type="password" class="form-control" id="password2" name="password2" required minlength="8"></div>
                </div>
                <button type="submit" class="btn btn-mbas btn-login"><i class="bi bi-shield-check"></i> Aktifkan Akaun</button>
            </form>
        <?php endif; ?>
        </div>
        <p class="login-help">Pautan jemputan sah selama <?= INVITE_DAYS ?> hari dan hanya boleh digunakan sekali.</p>
    </div>
</div>
<script src="assets/js/app.js?v=5"></script>
</body>
</html>
