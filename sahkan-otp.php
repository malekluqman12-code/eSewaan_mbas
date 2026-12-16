<?php
/**
 * Pengesahan e-mel Pemilik Premis melalui OTP 6 digit.
 *
 * Halaman ini dibuka selepas daftar.php (atau selepas log masuk bagi akaun
 * yang belum disahkan). Akaun hanya dianggap BERDAFTAR selepas OTP disahkan:
 * status `pending_otp` -> `pending_approval` (menunggu kelulusan Admin MBAS).
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/otp.php';

if (current_user()) { header('Location: ' . home_for(user_role())); exit; }

// Selepas berjaya: papar mesej sekali sahaja (corak Post/Redirect/Get)
$done = $_SESSION['otp_done'] ?? null;
if (isset($_GET['selesai']) && $done) {
    unset($_SESSION['otp_done']);
} else {
    $done = null;
    $uid = (int)($_SESSION['otp_uid'] ?? 0);
    $acc = $uid ? db_row("SELECT id, name, email, status FROM users WHERE id = ?", [$uid]) : null;
    if (!$acc || $acc['status'] !== 'pending_otp') {
        unset($_SESSION['otp_uid']);
        header('Location: login.php'); exit;
    }
    $user = ['uid' => (int)$acc['id'], 'name' => $acc['name'], 'email' => $acc['email']];
}

$error = '';
if (!$done && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'resend') {
        $r = otp_issue($user);
        $r['ok'] ? set_flash('Kod baharu telah dihantar ke e-mel anda.') : set_flash($r['error'], false);
        header('Location: sahkan-otp.php'); exit;
    }

    if ($action === 'verify') {
        $r = otp_verify($user['uid'], $_POST['code'] ?? '');
        if (!$r['ok']) {
            $error = $r['error'];
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            db_run("UPDATE users SET status = 'pending_approval', email_verified_at = NOW()
                     WHERE id = ? AND status = 'pending_otp'", [$user['uid']]);
            // Maklumkan Super Admin & Admin yang ada modul Pengurusan Pemilik
            db_run("INSERT INTO notifications (user_id, type, title, message, link)
                    SELECT u.id, 'owner_application', 'Permohonan akaun portal baharu', ?, 'pemilik.php#permohonan'
                      FROM users u JOIN roles r ON r.id = u.role_id
                     WHERE u.status = 'active' AND (r.code = 'superadmin' OR EXISTS (
                           SELECT 1 FROM user_permissions up JOIN modules m ON m.id = up.module_id
                            WHERE up.user_id = u.id AND m.code = 'pemilik'))",
                   [$user['name'] . ' telah mendaftar dan mengesahkan e-mel. Menunggu semakan.']);
            $pdo->commit();
            audit_log('owner.email_verified', 'users', $user['uid'], ['status' => 'pending_otp'], ['status' => 'pending_approval'], $user['uid']);

            unset($_SESSION['otp_uid']);
            $_SESSION['otp_done'] = ['name' => $user['name'], 'email' => $user['email']];
            header('Location: sahkan-otp.php?selesai=1'); exit;
        }
    }
}

if (!$done) {
    $st = otp_status($user['uid']);
    $st['ttl_secs'] = otp_rules()['ttl'] * 60;   // 5 minit = 300 saat (bar pemasa)
}

/** Sembunyikan sebahagian e-mel: ah***@contoh.mbas */
function mask_email($email)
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
    <title>Pengesahan E-mel | <?= APP_NAME ?></title>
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
            <h2>Daftar akaun portal Pemilik Premis.</h2>
            <p>Urus sewaan premis anda secara dalam talian — semak bil, buat pembayaran dan muat turun resit rasmi pada bila-bila masa.</p>
            <div class="hero-features">
                <div><i class="bi bi-1-circle"></i> Isi maklumat diri &amp; sahkan e-mel dengan kod OTP</div>
                <div><i class="bi bi-2-circle"></i> MBAS mengesahkan maklumat anda (1–3 hari bekerja)</div>
                <div><i class="bi bi-3-circle"></i> Log masuk menggunakan e-mel &amp; kata laluan</div>
            </div>
        </div>
        <div class="hero-foot">&copy; <?= date('Y') ?> <?= ORG_NAME ?></div>
    </section>

    <section class="login-panel">
        <div class="login-card" style="max-width:520px">
            <div class="login-brand">
                <?= mbas_logo('lg') ?>
                <h1>Pengesahan <span>E-mel</span></h1>
                <p>Sistem eSewaan MBAS · <?= ORG_NAME ?></p>
            </div>

        <?php if ($done): ?>
            <div class="login-box text-center text-lg-start">
                <div class="stat-icon mb-3 mx-auto mx-lg-0" style="width:60px;height:60px;font-size:1.6rem;background:#E8F6EF;color:#1E8E5A"><i class="bi bi-check-lg"></i></div>
                <h2 class="h5 fw-bold">Pendaftaran Diterima</h2>
                <p class="text-muted">Terima kasih, <strong><?= e($done['name']) ?></strong>. E-mel anda telah disahkan. Permohonan akaun anda sedang <strong>menunggu pengesahan</strong> oleh pihak MBAS dalam tempoh 1–3 hari bekerja.</p>
                <dl class="info-grid p-3 rounded-3 my-4 text-start" style="background:var(--mbas-bg)">
                    <div><dt>ID Log Masuk</dt><dd class="mono text-mbas"><?= e($done['email']) ?></dd></div>
                    <div><dt>Status</dt><dd><?= status_badge('Menunggu') ?></dd></div>
                </dl>
                <p class="small text-muted">Anda boleh log masuk menggunakan e-mel dan kata laluan selepas akaun diluluskan.</p>
                <a href="login.php" class="btn btn-mbas btn-login"><i class="bi bi-box-arrow-in-right"></i> Ke Halaman Log Masuk</a>
            </div>
        <?php else: ?>
            <?= flash() ?>
            <?php if ($error): ?>
                <div class="login-error"><i class="bi bi-exclamation-circle-fill"></i> <?= e($error) ?></div>
            <?php endif; ?>

            <form class="login-box" method="post" action="sahkan-otp.php" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="verify">
                <p class="text-muted mb-3">Kod pengesahan 6 digit telah dihantar ke <strong class="text-mbas"><?= e(mask_email($user['email'])) ?></strong>. Masukkan kod tersebut untuk melengkapkan pendaftaran.</p>

                <label class="form-label" for="code">Kod Pengesahan <span class="req">*</span></label>
                <input class="form-control mono text-center<?= $error ? ' is-invalid' : '' ?>" id="code" name="code"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" autofocus required
                       placeholder="••••••" style="font-size:1.6rem;letter-spacing:.5em;padding:12px"<?= $st['usable'] ? '' : ' disabled' ?>>
                <div class="field-error d-none" id="codeError"><i class="bi bi-exclamation-circle"></i> <span></span></div>
                <?php if ($st['usable']): ?>
                    <div class="otp-timer-bar" aria-hidden="true"><i id="otpBar" style="width:<?= round(100 * $st['secs_left'] / max(1, $st['ttl_secs'])) ?>%"></i></div>
                <?php endif; ?>
                <div class="form-text d-flex justify-content-between mt-2">
                    <span id="otpTimer">
                    <?php if ($st['usable']): ?>
                        <i class="bi bi-clock"></i> Kod tamat dalam <strong data-countdown="<?= $st['secs_left'] ?>" data-total="<?= $st['ttl_secs'] ?>"><?= sprintf('%d:%02d', intdiv($st['secs_left'], 60), $st['secs_left'] % 60) ?></strong>
                    <?php else: ?>
                        <span class="text-danger"><i class="bi bi-exclamation-circle"></i> Tiada kod aktif. Sila minta kod baharu.</span>
                    <?php endif; ?>
                    </span>
                    <?php if ($st['usable']): ?><span id="otpTries">Baki cubaan: <?= $st['tries_left'] ?></span><?php endif; ?>
                </div>

                <button type="submit" class="btn btn-mbas btn-login mt-4" id="verifyBtn"<?= $st['usable'] ? '' : ' disabled' ?>><i class="bi bi-shield-check"></i> Sahkan Kod</button>
            </form>

            <form method="post" action="sahkan-otp.php" class="text-center mt-3">
                <?= csrf_field() ?><input type="hidden" name="action" value="resend">
                <?php if ($st['resends_left'] <= 0): ?>
                    <p class="small text-muted mb-0">Had hantar semula telah dicapai. Sila cuba lagi selepas 1 jam.</p>
                <?php else: ?>
                    <span class="small text-muted">Tidak menerima kod?</span>
                    <button type="submit" class="btn btn-link btn-sm fw-semibold p-0 ms-1 align-baseline" id="resendBtn" <?= $st['resend_in'] > 0 ? 'disabled' : '' ?>>Hantar semula kod</button>
                    <?php if ($st['resend_in'] > 0): ?>
                        <span class="small text-muted" id="resendWait">(<span data-countdown="<?= $st['resend_in'] ?>" data-enable="resendBtn"><?= $st['resend_in'] ?></span>s)</span>
                    <?php endif; ?>
                    <div class="small text-muted mt-1">Baki hantar semula: <?= $st['resends_left'] ?></div>
                <?php endif; ?>
            </form>

            <?php if (MAIL_MODE === 'log' && ($mail = dev_last_mail($user['email']))): ?>
                <details class="demo-box mt-4">
                    <summary class="demo-title" style="cursor:pointer"><i class="bi bi-envelope-open"></i> Peti mel pembangunan (MAIL_MODE = log)</summary>
                    <p class="small text-muted mt-2 mb-2">E-mel belum dihantar secara sebenar. Kandungan disimpan dalam <code>data/mail/</code>. Bahagian ini hilang apabila MAIL_MODE ditukar kepada <code>mail</code>.</p>
                    <div style="background:#fff;border:1px solid var(--mbas-border);border-radius:8px;padding:8px;font-size:.85rem"><?= preg_replace('/^<!--.*?-->\s*/s', '', $mail) ?></div>
                </details>
            <?php endif; ?>
        <?php endif; ?>

            <p class="login-help">Salah alamat e-mel? <a href="daftar.php" class="fw-semibold">Daftar semula</a> · <a href="login.php" class="fw-semibold">Log masuk</a></p>
        </div>
    </section>
</div>
<script src="assets/js/app.js?v=3"></script>
<script>
(function () {
    var MSG_EXPIRED = 'Kod telah tamat tempoh. Sila minta kod baharu.';
    var MSG_INCOMPLETE = 'Sila masukkan kod 6 digit.';
    var code = document.getElementById('code'), verifyBtn = document.getElementById('verifyBtn'), boxes = [];

    // Kotak kod 6 digit (input asal disembunyikan tetapi tetap dihantar sebagai "code")
    if (code) {
        var wrap = document.createElement('div');
        wrap.className = 'otp-boxes' + (code.classList.contains('is-invalid') ? ' is-invalid' : String());
        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', 'Kod Pengesahan');
        for (var i = 0; i < 6; i++) {
            var b = document.createElement('input');
            b.type = 'text'; b.className = 'otp-box'; b.inputMode = 'numeric'; b.maxLength = i === 0 ? 6 : 1;
            b.autocomplete = i === 0 ? 'one-time-code' : 'off';
            b.setAttribute('aria-label', 'Digit ' + (i + 1));
            b.disabled = code.disabled;
            wrap.appendChild(b); boxes.push(b);
        }
        code.parentNode.insertBefore(wrap, code);
        code.type = 'hidden'; code.removeAttribute('autofocus');

        var sync = function () {
            code.value = boxes.map(function (x) { return x.value; }).join(String());
            boxes.forEach(function (x) { x.classList.toggle('filled', !!x.value); });
            if (code.value.length === 6) { wrap.classList.remove('is-invalid'); hideErr(); }
        };
        var fill = function (from, digits) {
            for (var k = 0; k < digits.length && from + k < 6; k++) boxes[from + k].value = digits[k];
            sync();
            boxes[Math.min(from + digits.length, 5)].focus();
        };
        boxes.forEach(function (b, idx) {
            b.addEventListener('input', function () {
                var d = b.value.replace(/\D/g, String());
                b.value = String();
                if (d) fill(idx, d); else sync();
            });
            b.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !b.value && idx > 0) { boxes[idx - 1].value = String(); boxes[idx - 1].focus(); sync(); e.preventDefault(); }
                if (e.key === 'ArrowLeft' && idx > 0) boxes[idx - 1].focus();
                if (e.key === 'ArrowRight' && idx < 5) boxes[idx + 1].focus();
            });
            b.addEventListener('paste', function (e) {
                var d = ((e.clipboardData || window.clipboardData).getData('text') || String()).replace(/\D/g, String());
                if (d) { e.preventDefault(); fill(idx, d.slice(0, 6 - idx)); }
            });
            b.addEventListener('focus', function () { b.select(); });
        });
        if (!code.disabled) boxes[0].focus();

        code.form.addEventListener('submit', function (e) {
            sync();
            if (code.value.length !== 6) {
                e.preventDefault();
                wrap.classList.add('is-invalid');
                showErr(MSG_INCOMPLETE);
                var first = boxes.filter(function (x) { return !x.value; })[0];
                if (first) first.focus();
            }
        });
    }
    function showErr(m) { var el = document.getElementById('codeError'); if (!el) return; el.querySelector('span').textContent = m; el.classList.remove('d-none'); }
    function hideErr() { var el = document.getElementById('codeError'); if (el) el.classList.add('d-none'); }

    // Kiraan detik: masa tamat kod (dengan bar pemasa) & masa menunggu hantar semula
    document.querySelectorAll('[data-countdown]').forEach(function (el) {
        var s = parseInt(el.getAttribute('data-countdown'), 10), mmss = el.textContent.indexOf(':') > -1;
        var total = parseInt(el.getAttribute('data-total') || '0', 10), bar = document.getElementById('otpBar');
        var t = setInterval(function () {
            s--;
            if (bar && total) { bar.style.width = Math.max(0, 100 * s / total) + '%'; bar.parentNode.classList.toggle('low', s <= 60); }
            if (s <= 0) {
                clearInterval(t);
                var btn = el.getAttribute('data-enable');
                if (btn) { document.getElementById(btn).disabled = false; var w = document.getElementById('resendWait'); if (w) w.remove(); return; }
                // Kod tamat: kunci kotak & butang, minta kod baharu
                var timer = document.getElementById('otpTimer');
                timer.innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-circle"></i> </span>';
                timer.firstChild.appendChild(document.createTextNode(MSG_EXPIRED));
                var tries = document.getElementById('otpTries'); if (tries) tries.remove();
                boxes.forEach(function (x) { x.disabled = true; });
                if (verifyBtn) verifyBtn.disabled = true;
                return;
            }
            el.textContent = mmss ? Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2) : s;
        }, 1000);
    });
})();
</script>
</body>
</html>
