<?php
/**
 * eSewaan MBAS — Penghantar e-mel ringkas
 *
 * MAIL_MODE:
 *   'log'  (lalai) — e-mel TIDAK dihantar; disimpan sebagai fail HTML dalam
 *                    data/mail/ untuk ujian semasa pembangunan.
 *   'mail'         — dihantar melalui fungsi mail() PHP. Dalam Laragon,
 *                    tetapkan dahulu: Menu > Preferences > Mail Sender (Gmail).
 *
 * Tukar mod dengan pemboleh ubah persekitaran MAIL_MODE, atau ubah nilai lalai di bawah.
 */

define('MAIL_MODE', getenv('MAIL_MODE') ?: 'log');
define('MAIL_FROM', getenv('MAIL_FROM') ?: 'no-reply@mbas.gov.my');
define('MAIL_FROM_NAME', 'eSewaan MBAS');
define('MAIL_LOG_DIR', BASE_PATH . '/data/mail');

/** Hantar e-mel HTML. Pulangkan true jika berjaya. */
function send_mail(string $to, string $subject, string $html): bool
{
    if (MAIL_MODE === 'log') {
        if (!is_dir(MAIL_LOG_DIR)) mkdir(MAIL_LOG_DIR, 0775, true);
        $file = MAIL_LOG_DIR . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html';
        $doc = "<!-- Kepada: $to | Subjek: $subject | " . date('c') . " -->\n" . $html;
        return file_put_contents($file, $doc, LOCK_EX) !== false;
    }

    $headers = implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . mb_encode_mimeheader(MAIL_FROM_NAME, 'UTF-8') . ' <' . MAIL_FROM . '>',
    ]);
    $ok = @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $html, $headers);
    if (!$ok) error_log("[eSewaan MBAS] E-mel gagal dihantar kepada $to");
    return $ok;
}

/** E-mel terkini yang disimpan (mod 'log') untuk alamat tertentu — bantuan ujian sahaja. */
function dev_last_mail(string $to): ?string
{
    if (MAIL_MODE !== 'log' || !is_dir(MAIL_LOG_DIR)) return null;
    $files = glob(MAIL_LOG_DIR . '/*.html') ?: [];
    rsort($files);
    foreach (array_slice($files, 0, 50) as $f) {
        $c = (string)file_get_contents($f);
        if (strpos(strtok($c, "\n"), "Kepada: $to |") !== false) return $c;
    }
    return null;
}
