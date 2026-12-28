<?php
/**
 * Templat Surat Kelulusan / Surat Tawaran (HTML untuk dompdf).
 *
 * PENTING: Semua maklumat rasmi MBAS di bawah ialah PLACEHOLDER sementara. Jangan diisi
 * dengan maklumat rekaan — tukar hanya selepas MBAS memberikan format & kandungan rasmi.
 * Selagi SURAT_DRAF = true, setiap surat dipaparkan dengan tera air "DRAF — BELUM FORMAT RASMI".
 *
 * Kadar sewa / jumlah bayaran TIDAK dimasukkan sehingga disahkan oleh MBAS.
 * dompdf: CSS terhad (tiada flexbox/grid) — susun atur menggunakan jadual.
 */

const SURAT_TEMPLAT_VER = 'draf-1';
const SURAT_DRAF = true;   // tukar kepada false hanya selepas format rasmi MBAS dimasukkan

/** Placeholder maklumat rasmi (menunggu MBAS). */
const SURAT_RASMI = [
    'alamat'       => '[Alamat rasmi MBAS]',
    'telefon'      => '[No. Telefon MBAS]',
    'emel'         => '[E-mel rasmi MBAS]',
    'laman'        => '[Laman web rasmi MBAS]',
    'tajuk'        => [
        'kelulusan' => '[TAJUK RASMI] SURAT KELULUSAN PERMOHONAN SEWAAN RUMAH KEDAI MBAS',
        'tawaran'   => '[TAJUK RASMI] SURAT TAWARAN SEWAAN RUMAH KEDAI MBAS',
    ],
    'kandungan'    => '[KANDUNGAN RASMI SURAT — akan disediakan oleh pihak MBAS]',
    'syarat'       => '[SYARAT-SYARAT TAWARAN — akan disediakan oleh pihak MBAS]',
    'cogan'        => '[COGAN KATA / SLOGAN RASMI]',
    'tandatangan'  => '[Tandatangan pegawai / pernyataan cetakan komputer]',
    'pegawai'      => '[NAMA PEGAWAI]',
    'jawatan'      => '[JAWATAN PEGAWAI]',
    'bp'           => '[b.p. — menunggu pengesahan MBAS]',
    'sk'           => '[Senarai salinan kepada — jika ada]',
];

const SURAT_JENIS = ['kelulusan' => 'Surat Kelulusan', 'tawaran' => 'Surat Tawaran'];

/** Tarikh dalam Bahasa Melayu, cth. 28 Disember 2026. */
function surat_tarikh_bm($datetime)
{
    $bulan = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $t = strtotime((string)$datetime);
    return $t ? date('j', $t) . ' ' . $bulan[(int)date('n', $t)] . ' ' . date('Y', $t) : '';
}

/**
 * Bina HTML surat daripada snapshot.
 * $tanda: teks tera air tambahan (cth. 'PRATONTON'); tera air DRAF sentiasa dipaparkan selagi SURAT_DRAF.
 */
function surat_html(array $s, $tanda = '')
{
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $ph = fn($v) => '<span class="ph">' . $h($v) . '</span>';          // placeholder rasmi (berwarna)
    $val = fn($v) => ($v !== null && $v !== '') ? $h($v) : '<span class="ph">—</span>';
    $R = SURAT_RASMI;
    $jenis = $s['jenis'] ?? 'kelulusan';

    $logo = '';
    $lp = BASE_PATH . '/' . LOGO_PATH;
    if (is_file($lp) && ($bin = @file_get_contents($lp)) !== false) {
        $logo = '<img src="data:image/png;base64,' . base64_encode($bin) . '" style="width:70px">';
    }
    $orgAlamat = str_replace(['[Alamat rasmi MBAS]<br>', '<br>'], ['', ', '], ORG_ADDRESS);

    $tera = [];
    if (SURAT_DRAF) $tera[] = 'DRAF — BELUM FORMAT RASMI';
    if ($tanda !== '') $tera[] = $tanda;
    $teraHtml = $tera ? '<div class="tera">' . $h(implode(' · ', $tera)) . '</div>' : '';

    ob_start(); ?>
<!DOCTYPE html>
<html lang="ms"><head><meta charset="utf-8">
<style>
    @page { margin: 16mm 17mm 20mm 17mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1f2937; line-height: 1.35; }
    p { margin: 0 0 7px; }
    .jalur { height: 5px; margin-bottom: 10px; }
    .jalur td { padding: 0; height: 5px; }
    .kepala td { vertical-align: middle; }
    .org { font-size: 13pt; font-weight: bold; color: #0B2A5B; text-transform: uppercase; }
    .org-sub { font-size: 8.5pt; color: #4b5563; }
    .garis { border-bottom: 1.5px solid #0B2A5B; margin: 6px 0 8px; }
    .ruj td { padding: 1px 0; font-size: 9.5pt; }
    .ruj .lbl { color: #4b5563; padding-right: 6px; }
    .tajuk { font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 8px 0 8px; color: #0B2A5B; }
    table.butiran { width: 100%; border-collapse: collapse; margin: 4px 0 9px; }
    table.butiran td { border: 1px solid #cbd5e1; padding: 4px 8px; font-size: 9pt; }
    table.butiran td.k { width: 34%; background: #f1f5f9; color: #334155; font-weight: bold; }
    .ph { color: #b45309; font-style: italic; }
    .nota { border: 1px solid #93c5fd; background: #eff6ff; padding: 6px 9px; font-size: 9pt; margin: 9px 0; }
    .tt { margin-top: 14px; }
    .kaki { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7.5pt; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 3px; }
    .tera { position: fixed; top: 42%; left: -10%; width: 120%; text-align: center; font-size: 34pt; font-weight: bold;
            color: rgba(220, 38, 38, 0.13); transform: rotate(-30deg); }
</style></head>
<body>
<?= $teraHtml ?>
<div class="kaki">Dijana oleh Sistem eSewaan MBAS · No. Surat: <?= $h($s['letter_no'] ?? '') ?> · Ruj. Permohonan: <?= $h($s['ref_no'] ?? '') ?></div>

<table class="jalur" width="100%" cellspacing="0"><tr>
    <td style="background:#0B2A5B;width:70%"></td><td style="background:#F2B705;width:15%"></td><td style="background:#D92732;width:15%"></td>
</tr></table>
<table class="kepala" width="100%"><tr>
    <td style="width:80px"><?= $logo ?: $ph('[LOGO MBAS]') ?></td>
    <td>
        <div class="org"><?= $h(ORG_NAME) ?></div>
        <div class="org-sub"><?= $ph($R['alamat']) ?><?= $orgAlamat !== '' ? ', ' . $h(strip_tags($orgAlamat)) : '' ?></div>
        <div class="org-sub"><?= $ph($R['telefon']) ?> · <?= $ph($R['emel']) ?> · <?= $ph($R['laman']) ?></div>
    </td>
</tr></table>
<div class="garis"></div>

<table width="100%"><tr><td></td><td style="width:62%">
    <table class="ruj" align="right">
        <tr><td class="lbl">Ruj. Kami</td><td>: <?= $h($s['letter_no'] ?? '') ?></td></tr>
        <tr><td class="lbl">Ruj. Permohonan</td><td>: <?= $h($s['ref_no'] ?? '') ?></td></tr>
        <tr><td class="lbl">Tarikh</td><td>: <?= $h(surat_tarikh_bm($s['tarikh_surat'] ?? '')) ?></td></tr>
    </table>
</td></tr></table>

<div style="margin-top:4px">
    <strong><?= $val($s['nama'] ?? '') ?></strong><br>
    No. Kad Pengenalan: <?= $val($s['ic_no'] ?? '') ?><br>
    <?= nl2br($val($s['alamat'] ?? '')) ?>
</div>

<p style="margin-top:10px">Tuan/Puan,</p>
<div class="tajuk"><?= $ph($R['tajuk'][$jenis] ?? $R['tajuk']['kelulusan']) ?></div>

<p>Dengan hormatnya perkara di atas adalah dirujuk. Butiran permohonan adalah seperti berikut:</p>
<table class="butiran">
    <tr><td class="k">No. Rujukan Permohonan</td><td><?= $val($s['ref_no'] ?? '') ?></td></tr>
    <tr><td class="k">Nama Perniagaan</td><td><?= $val($s['business_name'] ?? '') ?></td></tr>
    <tr><td class="k">Jenis Perniagaan</td><td><?= $val($s['business_type'] ?? '') ?></td></tr>
    <tr><td class="k">Lokasi Rumah Kedai</td><td><?= $val($s['lokasi'] ?? '') ?></td></tr>
    <tr><td class="k">Alamat Lokasi</td><td><?= $val($s['alamat_lokasi'] ?? '') ?></td></tr>
    <tr><td class="k">No. Lot</td><td><?= $val($s['lot_no'] ?? '') ?> <?= !empty($s['premise_code']) ? '(' . $h($s['premise_code']) . ')' : '' ?></td></tr>
    <tr><td class="k">Tarikh Keputusan</td><td><?= $val(surat_tarikh_bm($s['tarikh_keputusan'] ?? '')) ?></td></tr>
</table>

<p><?= $ph($R['kandungan']) ?></p>
<p><?= $ph($R['syarat']) ?></p>

<div class="nota">Urusan perjanjian sewaan dan bayaran hendaklah dibuat secara bersemuka di kaunter Majlis Bandaraya Alor Setar. Tiada bayaran dalam talian melalui sistem ini. Sila bawa surat ini semasa hadir ke kaunter MBAS.</div>

<p>Sekian, terima kasih.</p>
<p><?= $ph($R['cogan']) ?></p>

<div class="tt">
    <div style="height:30px"><?= $ph($R['tandatangan']) ?></div>
    <strong><?= $ph($R['pegawai']) ?></strong><br>
    <?= $ph($R['jawatan']) ?><br>
    <?= $ph($R['bp']) ?><br>
    <?= $h(ORG_NAME) ?>
</div>

<p style="margin-top:10px;font-size:8.5pt">s.k. <?= $ph($R['sk']) ?></p>
</body></html>
<?php
    return ob_get_clean();
}
