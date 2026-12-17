<?php
/**
 * Tukar Kata Laluan — untuk semua peranan (Super Admin, Admin MBAS, Pemilik Premis).
 * Dibuka daripada menu profil di topbar.
 *
 * Syarat (sama seperti pendaftaran): sekurang-kurangnya 8 aksara, ada huruf dan nombor,
 * berbeza daripada kata laluan semasa. Kata laluan semasa mesti disahkan dahulu.
 * Disimpan dengan password_hash() dalam jadual users; tindakan direkod dalam audit_logs.
 */
$PAGE = 'tukar-kata-laluan'; $TITLE = 'Tukar Kata Laluan';
$ALLOW = ['superadmin', 'admin', 'pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);

const PW_MAX_FAILS = 5;          // cubaan kata laluan semasa yang salah
const PW_LOCK_SECS = 15 * 60;    // tempoh sekatan selepas had dicapai

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $uid = (int)current_user()['uid'];
    $cur = (string)($_POST['current'] ?? '');
    $p1  = (string)($_POST['password'] ?? '');
    $p2  = (string)($_POST['password2'] ?? '');

    // Sekatan sementara selepas terlalu banyak cubaan kata laluan semasa yang salah
    $lock = $_SESSION['pw_lock'] ?? ['n' => 0, 'until' => 0];
    if ($lock['until'] > time()) {
        $errors['current'] = 'Terlalu banyak cubaan salah. Sila cuba lagi selepas ' . ceil(($lock['until'] - time()) / 60) . ' minit.';
    } else {
        $hash = db_value('SELECT password_hash FROM users WHERE id = ?', [$uid]);
        if ($cur === '') $errors['current'] = 'Sila masukkan kata laluan semasa.';
        elseif (!$hash || !password_verify($cur, $hash)) {
            $lock['n']++;
            if ($lock['n'] >= PW_MAX_FAILS) { $lock = ['n' => 0, 'until' => time() + PW_LOCK_SECS]; }
            $_SESSION['pw_lock'] = $lock;
            $errors['current'] = 'Kata laluan semasa tidak betul.';
        }
        if (strlen($p1) < 8 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $errors['password'] = 'Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.';
        elseif ($cur !== '' && $p1 === $cur) $errors['password'] = 'Kata laluan baharu mesti berbeza daripada kata laluan semasa.';
        if (!isset($errors['password']) && $p1 !== $p2) $errors['password2'] = 'Pengesahan kata laluan tidak sepadan.';
    }

    if (!$errors) {
        db_run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), $uid]);
        unset($_SESSION['pw_lock']);
        session_regenerate_id(true);   // ID sesi baharu selepas perubahan kelayakan
        audit_log('user.password_change', 'users', $uid);
        set_flash('Kata laluan anda telah berjaya ditukar. Gunakan kata laluan baharu pada log masuk seterusnya.');
        header('Location: tukar-kata-laluan.php'); exit;
    }
}

require __DIR__ . '/includes/header.php';

function pw_err($errors, $k) { return isset($errors[$k]) ? '<div class="field-error"><i class="bi bi-exclamation-circle"></i> ' . e($errors[$k]) . '</div>' : ''; }
function pw_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
?>

<?php page_header('Tukar Kata Laluan', 'Kemas kini kata laluan log masuk akaun anda.'); ?>

<?= flash() ?>

<div class="row g-4">
    <div class="col-lg-8">
        <form class="card-mbas" method="post" action="tukar-kata-laluan.php" novalidate>
            <?= csrf_field() ?>
            <div class="card-head"><div><h2>Kata Laluan</h2><div class="sub">Akaun: <?= e($USER['email']) ?></div></div></div>
            <div class="card-body-mbas">
                <?php if ($errors): ?>
                    <div class="login-error mb-3"><i class="bi bi-exclamation-circle-fill"></i> <span>Sila semak semula <?= count($errors) ?> maklumat yang ditanda.</span></div>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="current">Kata Laluan Semasa <span class="req">*</span></label>
                        <input type="password" class="form-control<?= pw_inv($errors, 'current') ?>" id="current" name="current" autocomplete="current-password" required>
                        <?= pw_err($errors, 'current') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password">Kata Laluan Baharu <span class="req">*</span></label>
                        <input type="password" class="form-control<?= pw_inv($errors, 'password') ?>" id="password" name="password" minlength="8" autocomplete="new-password" required>
                        <?= pw_err($errors, 'password') ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password2">Sahkan Kata Laluan Baharu <span class="req">*</span></label>
                        <input type="password" class="form-control<?= pw_inv($errors, 'password2') ?>" id="password2" name="password2" minlength="8" autocomplete="new-password" required>
                        <?= pw_err($errors, 'password2') ?>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="showPw">
                            <label class="form-check-label small" for="showPw">Papar kata laluan</label>
                        </div>
                    </div>
                </div>
                <div class="form-actions">
                    <a href="<?= e(home_for($ROLE)) ?>" class="btn btn-light-mbas">Batal</a>
                    <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan Kata Laluan</button>
                </div>
            </div>
        </form>
    </div>
    <div class="col-lg-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Syarat Kata Laluan</h2></div></div>
            <div class="card-body-mbas small text-muted">
                <ul class="mb-0 ps-3">
                    <li>Sekurang-kurangnya 8 aksara</li>
                    <li>Mengandungi huruf dan nombor</li>
                    <li>Berbeza daripada kata laluan semasa</li>
                    <li>Jangan kongsi kata laluan dengan sesiapa</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var cb = document.getElementById('showPw');
    cb.addEventListener('change', function () {
        ['current', 'password', 'password2'].forEach(function (id) { document.getElementById(id).type = cb.checked ? 'text' : 'password'; });
    });
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
