<?php
/**
 * Profil Saya — Portal Pemilik (pangkalan data).
 * Boleh dikemaskini: No. Telefon & Alamat Surat-menyurat (owners + users.phone).
 * Nama, No. KP dan e-mel log masuk hanya dikemaskini oleh MBAS.
 * Tukar kata laluan (pilihan): peraturan sama seperti tukar-kata-laluan.php
 * (≥ 8 aksara, huruf & nombor, berbeza, kata laluan semasa disahkan, had 5 cubaan / 15 minit).
 */
$PAGE = 'profil'; $TITLE = 'Profil Saya'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);

$me = current_user();
$owner = db_row('SELECT * FROM owners WHERE user_id = ?', [(int)$me['uid']]);
$errors = [];
$form = ['phone' => $owner['phone'] ?? $me['phone'], 'address' => $owner['address'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form = ['phone' => trim((string)($_POST['phone'] ?? '')), 'address' => trim((string)($_POST['address'] ?? ''))];
    $cur = (string)($_POST['current'] ?? ''); $p1 = (string)($_POST['password'] ?? ''); $p2 = (string)($_POST['password2'] ?? '');
    $phoneDigits = preg_replace('/\D/', '', $form['phone']);
    if (!preg_match('/^[0-9 +\-]{9,15}$/', $form['phone']) || strlen($phoneDigits) < 9 || strlen($phoneDigits) > 12) $errors['phone'] = 'Sila masukkan No. Telefon yang sah.';
    if (mb_strlen($form['address']) > 255) $errors['address'] = 'Alamat terlalu panjang (maksimum 255 aksara).';

    $changePw = $cur !== '' || $p1 !== '' || $p2 !== '';
    if ($changePw) {
        $lock = $_SESSION['pw_lock'] ?? ['n' => 0, 'until' => 0];
        if ($lock['until'] > time()) {
            $errors['current'] = 'Terlalu banyak cubaan salah. Sila cuba lagi selepas ' . ceil(($lock['until'] - time()) / 60) . ' minit.';
        } else {
            $hash = db_value('SELECT password_hash FROM users WHERE id = ?', [(int)$me['uid']]);
            if ($cur === '') $errors['current'] = 'Sila masukkan kata laluan semasa.';
            elseif (!$hash || !password_verify($cur, $hash)) {
                $lock['n']++;
                if ($lock['n'] >= 5) $lock = ['n' => 0, 'until' => time() + 15 * 60];
                $_SESSION['pw_lock'] = $lock;
                $errors['current'] = 'Kata laluan semasa tidak betul.';
            }
            if (strlen($p1) < 8 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $errors['password'] = 'Kata laluan mesti sekurang-kurangnya 8 aksara dengan huruf dan nombor.';
            elseif ($cur !== '' && $p1 === $cur) $errors['password'] = 'Kata laluan baharu mesti berbeza daripada kata laluan semasa.';
            if (!isset($errors['password']) && $p1 !== $p2) $errors['password2'] = 'Pengesahan kata laluan tidak sepadan.';
        }
    }

    if (!$errors) {
        $old = ['phone' => $owner['phone'] ?? $me['phone'], 'address' => $owner['address'] ?? ''];
        $changed = array_diff_assoc($form, array_map('strval', $old));
        db()->beginTransaction();
        try {
            if ($changed) {
                if ($owner) db_run('UPDATE owners SET phone = ?, address = ? WHERE id = ?', [$form['phone'], $form['address'] ?: null, $owner['id']]);
                db_run('UPDATE users SET phone = ? WHERE id = ?', [$form['phone'], (int)$me['uid']]);
                audit_log('owner.profile_update', 'owners', $owner['id'] ?? null, array_intersect_key($old, $changed), $changed);
            }
            if ($changePw) {
                db_run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($p1, PASSWORD_DEFAULT), (int)$me['uid']]);
                audit_log('user.password_change', 'users', (int)$me['uid']);
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        if ($changePw) { unset($_SESSION['pw_lock']); session_regenerate_id(true); }
        set_flash(!$changed && !$changePw ? 'Tiada perubahan dibuat.' : 'Maklumat profil anda telah dikemaskini.' . ($changePw ? ' Kata laluan anda juga telah ditukar.' : ''), $changed || $changePw);
        header('Location: profil.php'); exit;
    }
}

function pf_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function pf_err($errors, $k, $default = '') {
    return isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : ($default ? '<div class="invalid-feedback">' . e($default) . '</div>' : '');
}
$since = db_value('SELECT MIN(start_date) FROM rentals WHERE owner_id = ?', [(int)($owner['id'] ?? 0)]) ?: ($owner['created_at'] ?? $me['created']);

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Profil Saya', 'Maklumat peribadi dan akaun log masuk.'); ?>

<?= flash() ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card-mbas pp-profile">
            <div class="pp-profile-band"></div>
            <div class="card-body-mbas pt-0">
                <span class="pp-avatar"><?= e($initials) ?></span>
                <h2 class="h5 fw-bold mb-1" style="color:var(--pp-ink)"><?= e($USER['name']) ?></h2>
                <div class="small text-muted mb-2"><?= e($USER['unit']) ?></div>
                <span class="role-tag role-tag-pemilik"><?= e($ROLES['pemilik']) ?></span>
                <ul class="pp-meta">
                    <li><span><i class="bi bi-person-vcard"></i> No. Akaun</span><strong class="mono"><?= e($USER['akaun'] ?: '—') ?></strong></li>
                    <li><span><i class="bi bi-envelope"></i> E-mel</span><strong class="text-break" data-no-i18n><?= e($USER['email']) ?></strong></li>
                    <li><span><i class="bi bi-calendar-check"></i> Berdaftar sejak</span><strong><?= $since ? date('d/m/Y', strtotime($since)) : '—' ?></strong></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <form class="card-mbas needs-validation" method="post" action="profil.php" novalidate>
            <?= csrf_field() ?>
            <div class="card-head"><div><h2><i class="bi bi-person-lines-fill"></i> Maklumat Peribadi</h2><div class="sub">Nama, No. KP dan e-mel log masuk hanya boleh dikemaskini di kaunter MBAS</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Nama Penuh</label><input class="form-control" value="<?= e($USER['name']) ?>" disabled></div>
                    <div class="col-md-6"><label class="form-label">No. Kad Pengenalan</label><input class="form-control" value="<?= e($USER['ic']) ?>" disabled></div>
                    <div class="col-md-6"><label class="form-label" for="pf-phone">No. Telefon <span class="req">*</span></label><input class="form-control<?= pf_inv($errors, 'phone') ?>" id="pf-phone" name="phone" value="<?= e($form['phone']) ?>" required pattern="[0-9 +\-]{9,15}" maxlength="20"><?= pf_err($errors, 'phone', 'Sila masukkan No. Telefon yang sah.') ?></div>
                    <div class="col-md-6"><label class="form-label">E-mel</label><input type="email" class="form-control" value="<?= e($USER['email']) ?>" disabled><div class="form-text">E-mel log masuk. Hubungi MBAS untuk menukar.</div></div>
                    <div class="col-12"><label class="form-label" for="pf-addr">Alamat Surat-menyurat</label><textarea class="form-control<?= pf_inv($errors, 'address') ?>" id="pf-addr" name="address" rows="2" maxlength="255"><?= e($form['address']) ?></textarea><?= pf_err($errors, 'address') ?></div>
                </div>
            </div>
            <div class="card-head" style="border-top:1px solid var(--pp-line, #E3EAF3)"><div><h2><i class="bi bi-shield-lock"></i> Tukar Kata Laluan</h2><div class="sub">Biarkan kosong jika tidak mahu menukar kata laluan</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label" for="pf-cur">Kata Laluan Semasa</label><input type="password" class="form-control<?= pf_inv($errors, 'current') ?>" id="pf-cur" name="current" autocomplete="current-password"><?= pf_err($errors, 'current') ?></div>
                    <div class="col-md-4"><label class="form-label" for="pf-new">Kata Laluan Baharu</label><input type="password" class="form-control<?= pf_inv($errors, 'password') ?>" id="pf-new" name="password" minlength="8" autocomplete="new-password"><div class="form-text">Minimum 8 aksara, mengandungi huruf dan nombor.</div><?= pf_err($errors, 'password', 'Kata laluan mestilah sekurang-kurangnya 8 aksara.') ?></div>
                    <div class="col-md-4"><label class="form-label" for="pf-new2">Sahkan Kata Laluan</label><input type="password" class="form-control<?= pf_inv($errors, 'password2') ?>" id="pf-new2" name="password2" autocomplete="new-password"><?= pf_err($errors, 'password2') ?></div>
                </div>
                <div class="form-actions"><a href="profil.php" class="btn btn-light-mbas">Batal</a><button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan Perubahan</button></div>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
