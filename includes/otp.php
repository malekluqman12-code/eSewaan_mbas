<?php
/**
 * eSewaan MBAS — OTP e-mel (6 digit)
 *
 * Peraturan (boleh diubah dalam jadual `settings`):
 *   otp_valid_minutes  = 5   tempoh sah kod
 *   otp_max_attempts   = 5   cubaan salah sebelum kod dibatalkan
 *   otp_resend_seconds = 60  tempoh menunggu sebelum boleh hantar semula
 *   otp_max_resend     = 3   had hantar semula dalam tempoh 1 jam
 *
 * Keselamatan:
 *   - Kod dijana dengan random_int() dan disimpan sebagai hash (password_hash).
 *   - Kod hanya boleh digunakan SEKALI (used_at diisi selepas berjaya).
 *   - Kod baharu membatalkan kod lama.
 */
require_once __DIR__ . '/mailer.php';

/** Nilai tetapan daripada jadual settings (dengan nilai lalai). */
function setting($key, $default = null)
{
    static $all = null;
    if ($all === null) $all = db_run('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
}

function otp_rules()
{
    return [
        'ttl'      => (int)setting('otp_valid_minutes', 5),
        'attempts' => (int)setting('otp_max_attempts', 5),
        'wait'     => (int)setting('otp_resend_seconds', 60),
        'resend'   => (int)setting('otp_max_resend', 3),
    ];
}

/** Kod OTP terkini bagi pengguna (atau null). */
function otp_latest($uid, $purpose = 'register')
{
    return db_row("SELECT *, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS secs_left,
                          TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS secs_since
                     FROM email_otps WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1", [$uid, $purpose]);
}

/**
 * Status untuk paparan: baki masa kod, bila boleh hantar semula, baki hantar semula.
 */
function otp_status($uid, $purpose = 'register')
{
    $r = otp_rules();
    $o = otp_latest($uid, $purpose);
    $sentLastHour = (int)db_value("SELECT COUNT(*) FROM email_otps WHERE user_id = ? AND purpose = ?
                                   AND created_at > NOW() - INTERVAL 1 HOUR", [$uid, $purpose]);
    $usable = $o && !$o['used_at'] && (int)$o['secs_left'] > 0 && (int)$o['attempts'] < (int)$o['max_attempts'];
    return [
        'usable'       => $usable,
        'secs_left'    => $usable ? (int)$o['secs_left'] : 0,
        'resend_in'    => $o ? max(0, $r['wait'] - (int)$o['secs_since']) : 0,
        'resends_left' => max(0, $r['resend'] - max(0, $sentLastHour - 1)),
        'tries_left'   => $o ? max(0, (int)$o['max_attempts'] - (int)$o['attempts']) : 0,
    ];
}

/**
 * Jana & hantar OTP baharu. Pulangkan ['ok' => bool, 'error' => string].
 * $user perlu mengandungi 'uid', 'name', 'email'.
 */
function otp_issue(array $user, $purpose = 'register')
{
    $r = otp_rules();
    $uid = (int)$user['uid'];
    $st = otp_status($uid, $purpose);
    $prev = otp_latest($uid, $purpose);

    if ($prev) {
        if ($st['resend_in'] > 0) return ['ok' => false, 'error' => 'Sila tunggu ' . $st['resend_in'] . ' saat sebelum meminta kod baharu.'];
        if ($st['resends_left'] <= 0) return ['ok' => false, 'error' => 'Had hantar semula telah dicapai. Sila cuba lagi selepas 1 jam.'];
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo = db();
    $pdo->beginTransaction();
    // Batalkan kod lama yang belum digunakan
    db_run("UPDATE email_otps SET expires_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()", [$uid, $purpose]);
    db_run("INSERT INTO email_otps (user_id, purpose, otp_hash, expires_at, max_attempts, resend_count, ip_address)
            VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE, ?, ?, ?)", [
        $uid, $purpose, password_hash($code, PASSWORD_DEFAULT), $r['ttl'], $r['attempts'],
        $prev ? $r['resend'] - $st['resends_left'] + 1 : 0,   // bilangan hantar semula dalam 1 jam
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
    $pdo->commit();

    $html = otp_email_html($user['name'], $code, $r['ttl'], $purpose);
    if (!send_mail($user['email'], 'Kod pengesahan eSewaan MBAS: ' . $code, $html)) {
        return ['ok' => false, 'error' => 'E-mel tidak dapat dihantar. Sila cuba lagi sebentar lagi.'];
    }
    return ['ok' => true, 'error' => ''];
}

/**
 * Sahkan kod. Pulangkan ['ok' => bool, 'error' => string].
 * Kod dikunci (FOR UPDATE) supaya tidak boleh digunakan dua kali serentak.
 */
function otp_verify($uid, $code, $purpose = 'register')
{
    $code = preg_replace('/\D/', '', (string)$code);
    if (strlen($code) !== 6) return ['ok' => false, 'error' => 'Sila masukkan kod 6 digit.'];

    $pdo = db();
    $pdo->beginTransaction();
    // Masa dibandingkan dalam MySQL (bukan PHP) supaya zon waktu sentiasa sama.
    $o = db_row("SELECT *, (expires_at <= NOW()) AS expired FROM email_otps
                  WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1 FOR UPDATE", [$uid, $purpose]);
    $fail = function ($msg) use ($pdo) { $pdo->commit(); return ['ok' => false, 'error' => $msg]; };

    if (!$o || $o['used_at'])                         return $fail('Tiada kod aktif. Sila minta kod baharu.');
    if ((int)$o['expired'] === 1)                     return $fail('Kod telah tamat tempoh. Sila minta kod baharu.');
    if ((int)$o['attempts'] >= (int)$o['max_attempts']) return $fail('Terlalu banyak cubaan salah. Sila minta kod baharu.');

    if (!password_verify($code, $o['otp_hash'])) {
        db_run('UPDATE email_otps SET attempts = attempts + 1 WHERE id = ?', [$o['id']]);
        $left = (int)$o['max_attempts'] - (int)$o['attempts'] - 1;
        return $fail($left > 0 ? "Kod tidak sah. Baki cubaan: $left." : 'Kod tidak sah. Had cubaan telah dicapai. Sila minta kod baharu.');
    }
    db_run('UPDATE email_otps SET used_at = NOW() WHERE id = ?', [$o['id']]);
    $pdo->commit();
    return ['ok' => true, 'error' => ''];
}

/** Kandungan e-mel OTP. */
function otp_email_html($name, $code, $ttl, $purpose = 'register')
{
    $n = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    return '<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;color:#26384A">'
         . '<div style="background:#102D4F;color:#fff;padding:16px 24px;border-radius:8px 8px 0 0;font-weight:bold">eSewaan MBAS · Majlis Bandaraya Alor Setar</div>'
         . '<div style="border:1px solid #D8E3EF;border-top:0;padding:24px;border-radius:0 0 8px 8px">'
         . "<p>Salam sejahtera $n,</p>"
         . ($purpose === 'reset_password'
             ? '<p>Gunakan kod berikut untuk menetapkan semula kata laluan akaun eSewaan MBAS anda:</p>'
             : '<p>Gunakan kod berikut untuk mengesahkan pendaftaran akaun portal Pemilik Premis anda:</p>')
         . '<p style="font-size:30px;letter-spacing:8px;font-weight:bold;color:#174A7E;background:#EAF3FC;padding:14px;text-align:center;border-radius:8px">' . $code . '</p>'
         . "<p>Kod ini sah selama <strong>$ttl minit</strong> dan hanya boleh digunakan sekali.</p>"
         . '<p style="font-size:13px;color:#5A6B7E">Jika anda tidak membuat ' . ($purpose === 'reset_password' ? 'permintaan ini' : 'pendaftaran ini') . ', abaikan e-mel ini. Jangan kongsi kod ini dengan sesiapa, termasuk kakitangan MBAS.</p>'
         . '</div></div>';
}
