<?php
/**
 * eSewaan MBAS — Pertukaran bahasa (BM / EN)
 *
 * Pilihan bahasa ditukar melalui ?lang=bm|en dan disimpan dalam cookie
 * `mbas_lang` (1 tahun), jadi ia kekal apabila pengguna berpindah halaman,
 * log masuk atau log keluar. Bahasa lalai: BM.
 *
 * Sistem terjemahan:
 *  - Kamus BM → EN berada dalam includes/lang/en.php (satu sumber untuk semua).
 *  - t('Teks BM') memulangkan teks mengikut bahasa semasa.
 *  - Dalam mod EN, i18n_start() menapis keseluruhan output HTML halaman:
 *    teks, placeholder, title, aria-label, alt, mesej confirm() dan teks
 *    dalam skrip sebaris diterjemah melalui kamus yang sama. Halaman PHP
 *    tidak perlu diubah satu per satu, dan data (nama, kod, amaun) kekal.
 *  - assets/js/app.js membaca window.MBAS_I18N untuk mesej toast/dialog.
 */

const LANGS = ['bm' => 'BM', 'en' => 'EN'];
const LANG_COOKIE = 'mbas_lang';

function current_lang()
{
    static $lang = null;
    if ($lang !== null) return $lang;

    $req = strtolower($_GET['lang'] ?? '');
    if (isset(LANGS[$req])) {
        $lang = $req;
        if (($_COOKIE[LANG_COOKIE] ?? '') !== $req && !headers_sent()) {
            setcookie(LANG_COOKIE, $req, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
        }
        $_COOKIE[LANG_COOKIE] = $req;
        return $lang;
    }
    $c = $_COOKIE[LANG_COOKIE] ?? 'bm';
    return $lang = isset(LANGS[$c]) ? $c : 'bm';
}

/** Atribut <html lang="..."> */
function html_lang() { return current_lang() === 'en' ? 'en' : 'ms'; }

/** URL halaman semasa dengan parameter lang ditukar (parameter lain dikekalkan). */
function lang_url($code)
{
    $q = $_GET;
    $q['lang'] = $code;
    $path = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
    return e($path . '?' . http_build_query($q));
}

/** Butang pertukaran bahasa BM | EN. */
function lang_switcher($extraClass = '')
{
    $cur = current_lang();
    $h = '<div class="lang-switch ' . e($extraClass) . '" role="group" aria-label="' . e(t('Pilih bahasa')) . '">'
       . '<i class="bi bi-globe2" aria-hidden="true"></i>';
    foreach (LANGS as $code => $label) {
        $active = $code === $cur;
        $h .= '<a href="' . lang_url($code) . '" class="' . ($active ? 'active' : '') . '" lang="' . ($code === 'en' ? 'en' : 'ms') . '"'
            . ($active ? ' aria-current="true"' : '') . ' title="' . ($code === 'en' ? 'English' : 'Bahasa Melayu') . '">' . $label . '</a>';
    }
    return $h . '</div>';
}

/* ------------------------------------------------------------------ */
/*  Kamus                                                              */
/* ------------------------------------------------------------------ */

/** Muat kamus EN sekali sahaja. */
function i18n_dict()
{
    static $d = null;
    if ($d !== null) return $d;
    $d = require __DIR__ . '/lang/en.php';

    // Normalkan kunci (ruang berganda → satu) dan bina indeks tanpa huruf besar/kecil
    $text = [];
    $ci = [];
    foreach ($d['text'] as $bm => $en) {
        $k = i18n_norm($bm);
        $text[$k] = $en;
        $ci[mb_strtolower($k)] ??= $en;
    }
    foreach ($d['months'] as $bm => $en) { $text[$bm] ??= $en; $ci[mb_strtolower($bm)] ??= $en; }
    foreach ($d['months_short'] as $bm => $en) { $text[$bm] ??= $en; }
    $d['text'] = $text;
    $d['ci'] = $ci;

    $pat = [];
    foreach ($d['patterns'] as $re => $to) $pat['~^' . $re . '$~u'] = $to;
    $d['patterns'] = $pat;

    $full = implode('|', array_keys($d['months']));
    $short = implode('|', array_keys($d['months_short']));
    $d['month_re'] = [
        '~\b(' . $full . ')\b(?=\s+\d{4})~u',              // Disember 2026
        '~(?<=\d\s)(' . $short . ')\b~u',                   // 15 Dis
        '~\b(' . $short . ')\b(?=\s+\d{4})~u',              // Dis 2026
    ];
    return $d;
}

function i18n_norm($s) { return trim(preg_replace('~\s+~u', ' ', $s)); }

/** Tukar nama bulan & masa (pagi/petang) dalam teks. */
function i18n_dates($s)
{
    $d = i18n_dict();
    $s = preg_replace_callback($d['month_re'][0], fn($m) => $d['months'][$m[1]], $s);
    $s = preg_replace_callback($d['month_re'][1], fn($m) => $d['months_short'][$m[1]], $s);
    $s = preg_replace_callback($d['month_re'][2], fn($m) => $d['months_short'][$m[1]], $s);
    $s = preg_replace('~(\d{1,2}[:.]\d{2})\s*pagi\b~u', '$1 AM', $s);
    $s = preg_replace('~(\d{1,2}[:.]\d{2})\s*(petang|tengah hari|malam)\b~u', '$1 PM', $s);
    return $s;
}

/**
 * Terjemah satu teks (biasa, tanpa entiti HTML). Pulangkan null jika tiada
 * terjemahan — supaya pemanggil boleh mengekalkan teks asal tepat-tepat.
 * $loose = false: hanya padanan tepat (untuk literal dalam skrip).
 */
function i18n_lookup($s, $loose = true)
{
    $k = i18n_norm($s);
    if ($k === '' || !preg_match('~\pL~u', $k)) return null;
    if (!$loose) return i18n_dict()['text'][$k] ?? null;

    // Padanan tepat dahulu; teks gabungan dipecah sebelum corak dinamik
    // supaya corak seperti "Tarikh akhir (.+)" tidak menelan bahagian lain.
    $r = i18n_core($k, false);
    if ($r !== null) return $r;

    // Teks gabungan: "Dis 2026 · Pindahan Bank · 10/12/2026", "Tajuk | eSewaan MBAS"
    foreach ([' · ', ' | ', ' — ', ' – '] as $sep) {
        if (strpos($k, $sep) === false) continue;
        $bits = explode($sep, $k);
        $hit = false;
        foreach ($bits as &$b) {
            $x = i18n_core($b);
            if ($x === null) $x = i18n_dates($b);
            if ($x !== $b) { $hit = true; $b = $x; }
        }
        unset($b);
        if ($hit) return implode($sep, $bits);
    }
    $r = i18n_core($k);
    if ($r !== null) return $r;
    // Tarikh sahaja (cth. "15 Dis 2026", "Disember 2026", "10:24 pagi")
    $dt = i18n_dates($k);
    return $dt !== $k ? $dt : null;
}

/** Padanan kamus: tepat → huruf besar/kecil → corak dinamik → tanpa tanda baca hujung. */
function i18n_core($k, $patterns = true)
{
    $d = i18n_dict();
    if (isset($d['text'][$k])) return $d['text'][$k];

    // Huruf besar penuh (cth. JUMLAH TUNGGAKAN) atau beza huruf besar/kecil
    $lc = mb_strtolower($k);
    if ($k === mb_strtoupper($k) && isset($d['ci'][$lc])) {   // HURUF BESAR sahaja; data huruf kecil (cth. ID 'admin') tidak disentuh
        $en = $d['ci'][$lc];
        return ($k === mb_strtoupper($k)) ? mb_strtoupper($en) : $en;
    }
    // Teks dinamik
    if ($patterns) foreach ($d['patterns'] as $re => $to) {
        if (preg_match($re, $k)) return i18n_dates(preg_replace($re, $to, $k));
    }
    // Akhiran titik bertindih / tanda bintang / titik
    if (preg_match('~^(.*?)(\s*[:*.]+)$~u', $k, $m) && $m[1] !== '') {
        $r = i18n_core($m[1], $patterns);
        if ($r !== null) return $r . $m[2];
    }
    return null;
}

/** Terjemah teks BM → bahasa semasa. */
function t($bm)
{
    if (current_lang() !== 'en') return $bm;
    return i18n_lookup($bm) ?? $bm;
}

/** Senarai mesej untuk assets/js/app.js (window.MBAS_I18N). */
function i18n_js_map()
{
    $d = i18n_dict();
    $out = [];
    foreach ($d['js'] as $bm) $out[$bm] = $d['text'][i18n_norm($bm)] ?? $bm;
    return $out;
}

/* ------------------------------------------------------------------ */
/*  Penapis output HTML (mod EN)                                       */
/* ------------------------------------------------------------------ */

/** Mulakan penapis terjemahan untuk keseluruhan halaman (mod EN sahaja). */
function i18n_start()
{
    static $on = false;
    if ($on || current_lang() !== 'en' || PHP_SAPI === 'cli') return;
    $on = true;
    ob_start('i18n_translate_html');
}

/** Ganti teks dalam satu segmen yang dikodkan HTML, kekalkan ruang di sekeliling. */
function i18n_html_text($raw, $loose = true)
{
    if (!preg_match('~\pL~u', $raw)) return $raw;
    $plain = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $en = i18n_lookup($plain, $loose);
    if ($en === null) return $raw;
    preg_match('~^\s*~u', $raw, $a);
    preg_match('~\s*$~u', $raw, $b);
    return $a[0] . htmlspecialchars($en, ENT_QUOTES, 'UTF-8') . $b[0];
}

/** Terjemah literal rentetan '...' / "..." dalam kod JS (skrip atau atribut on*). */
function i18n_js_literals($js, $encoded = false)
{
    $q = $encoded ? '(&#0?39;|&quot;|\'|")' : '(\'|")';
    return preg_replace_callback('~' . $q . '((?:(?!\1).){2,300}?)\1~u', function ($m) use ($encoded) {
        $inner = $m[2];
        if (!$encoded && strpos($inner, '\\') !== false) return $m[0];
        $plain = $encoded ? html_entity_decode($inner, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $inner;
        $en = i18n_lookup($plain, $encoded);   // atribut on*: boleh guna corak dinamik
        if ($en === null) return $m[0];
        $en = str_replace(["'", '"'], ['’', '”'], $en);
        return $m[1] . ($encoded ? htmlspecialchars($en, ENT_QUOTES, 'UTF-8') : $en) . $m[1];
    }, $js);
}

/** Callback ob_start: terjemah halaman HTML penuh. */
function i18n_translate_html($html)
{
    // Hanya HTML (bukan muat turun / JSON / redirect kosong)
    foreach (headers_list() as $h) {
        if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) return $html;
    }
    if ($html === '' || stripos($html, '<') === false) return $html;

    // Frasa HTML khas (sebelum terjemahan teks biasa)
    $html = strtr($html, i18n_dict()['html'] ?? []);

    // Asingkan skrip, gaya dan blok yang ditanda data-no-i18n
    $parts = preg_split('~(<script\b[^>]*>.*?</script>|<style\b[^>]*>.*?</style>|<textarea\b[^>]*>.*?</textarea>)~is',
        $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    foreach ($parts as $i => &$p) {
        if ($i % 2 === 1) {
            if (stripos($p, '<script') === 0 && !preg_match('~^<script\b[^>]*\bsrc=~i', $p)) {
                $p = preg_replace_callback('~^(<script\b[^>]*>)(.*)(</script>)$~is',
                    fn($m) => $m[1] . i18n_js_literals($m[2]) . $m[3], $p);
            } elseif (stripos($p, '<textarea') === 0) {
                // Hanya placeholder textarea; kandungan (data pengguna) dikekalkan
                $p = preg_replace_callback('~^<textarea\b[^>]*>~i', fn($m) => i18n_attrs($m[0]), $p);
            }
            continue;
        }
        // Tag: terjemah atribut berkaitan
        $p = preg_replace_callback('~<[a-zA-Z][^>]*>~', fn($m) => i18n_attrs($m[0]), $p);
        // Teks antara tag
        $p = preg_replace_callback('~>([^<>]+)<~u', fn($m) => '>' . i18n_html_text($m[1]) . '<', $p);
    }
    unset($p);
    $html = implode('', $parts);

    // Mesej untuk app.js — disisip selepas terjemahan supaya kuncinya kekal BM
    $js = '<script>window.MBAS_I18N=' . json_encode(i18n_js_map(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>';
    $pos = stripos($html, '</head>');
    return $pos === false ? $html : substr_replace($html, $js, $pos, 0);
}

/** Terjemah atribut yang dipaparkan kepada pengguna dalam satu tag. */
function i18n_attrs($tag)
{
    $tag = preg_replace_callback('~\b(placeholder|title|aria-label|alt|data-confirm|data-demo-save|data-title|data-title-new|data-title-edit|data-bs-original-title)="([^"]*)"~i',
        fn($m) => $m[1] . '="' . i18n_html_text($m[2]) . '"', $tag);
    // Butang input (value dipaparkan sebagai teks butang)
    if (preg_match('~^<input\b[^>]*\btype="(submit|button|reset)"~i', $tag)) {
        $tag = preg_replace_callback('~\bvalue="([^"]*)"~i', fn($m) => 'value="' . i18n_html_text($m[1]) . '"', $tag);
    }
    // confirm('...') / mbasToast('...') dalam atribut on*
    return preg_replace_callback('~\b(on[a-z]+)="([^"]*)"~i',
        fn($m) => $m[1] . '="' . i18n_js_literals($m[2], true) . '"', $tag);
}
