<?php
/**
 * Tetapan Sistem (Super Admin sahaja) — disimpan dalam jadual `settings`.
 * Bahagian (GET ?bahagian=): organisasi, kadar, pembayaran, notifikasi, keselamatan, sandaran.
 * POST (CSRF) menyimpan bahagian semasa; setiap perubahan direkod dalam audit log (settings.update).
 * Sandaran Data: senarai fail backup dalam database/backup/ (baca sahaja; tiada muat turun melalui web).
 */
$PAGE = 'tetapan'; $TITLE = 'Tetapan Sistem'; $ALLOW = ['superadmin'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/tetapan_lib.php';

$SECTIONS = [
    'organisasi'  => ['bi-building', 'Maklumat Organisasi'],
    'kadar'       => ['bi-cash-coin', 'Kadar & Caj'],
    'pembayaran'  => ['bi-credit-card', 'Kaedah Pembayaran'],
    'notifikasi'  => ['bi-bell', 'Notifikasi'],
    'keselamatan' => ['bi-shield-lock', 'Keselamatan'],
    'sandaran'    => ['bi-database', 'Sandaran Data'],
];
$sec = isset($SECTIONS[$_GET['bahagian'] ?? $_POST['bahagian'] ?? '']) ? ($_GET['bahagian'] ?? $_POST['bahagian']) : 'organisasi';
$S = settings_all();
$v = fn($k, $d = '') => array_key_exists($k, $S) ? (string)$S[$k] : $d;
$errors = [];
$in = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sec !== 'sandaran') {
    csrf_check();
    $t = fn($k) => trim((string)($_POST[$k] ?? ''));
    $int = function ($k, $min, $max, $msg) use (&$errors, &$in, $t) {
        $x = $t($k);
        if (!preg_match('/^\d+$/', $x) || (int)$x < $min || (int)$x > $max) $errors[$k] = $msg; else $in[$k] = (string)(int)$x;
    };
    if ($sec === 'organisasi') {
        $in = ['org_name' => $t('org_name'), 'org_short' => $t('org_short'), 'org_address' => $t('org_address'),
               'org_phone' => $t('org_phone'), 'org_email' => $t('org_email'), 'org_website' => $t('org_website')];
        if ($in['org_name'] === '' || mb_strlen($in['org_name']) > 150) $errors['org_name'] = 'Nama organisasi diperlukan (maksimum 150 aksara).';
        if ($in['org_short'] === '' || mb_strlen($in['org_short']) > 10) $errors['org_short'] = 'Singkatan diperlukan (maksimum 10 aksara).';
        if (mb_strlen($in['org_address']) > 255) $errors['org_address'] = 'Alamat terlalu panjang (maksimum 255 aksara).';
        if ($in['org_phone'] !== '' && !preg_match('/^[0-9 +\-()]{7,20}$/', $in['org_phone'])) $errors['org_phone'] = 'Format no. telefon tidak sah.';
        if ($in['org_email'] !== '' && !filter_var($in['org_email'], FILTER_VALIDATE_EMAIL)) $errors['org_email'] = 'Format e-mel tidak sah.';
        if ($in['org_website'] !== '' && (!preg_match('~^https?://~i', $in['org_website']) || !filter_var($in['org_website'], FILTER_VALIDATE_URL))) $errors['org_website'] = 'Format alamat laman web tidak sah (mula dengan https://).';
    } elseif ($sec === 'kadar') {
        $p = $t('late_charge_percent');
        if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $p) || (float)$p > 50) $errors['late_charge_percent'] = 'Kadar caj lewat mesti antara 0 dan 50 (maksimum 2 tempat perpuluhan).';
        else $in['late_charge_percent'] = number_format((float)$p, 2, '.', '');
        $int('bill_due_day', 0, 28, 'Pilih hari tarikh akhir yang sah.');
    } elseif ($sec === 'pembayaran') {
        $in = ['pay_bank_name' => $t('pay_bank_name'), 'pay_bank_account' => $t('pay_bank_account'), 'pay_bank_holder' => $t('pay_bank_holder')];
        if (mb_strlen($in['pay_bank_name']) > 60) $errors['pay_bank_name'] = 'Nama bank terlalu panjang (maksimum 60 aksara).';
        if ($in['pay_bank_account'] !== '' && !preg_match('/^[0-9 \-]{6,30}$/', $in['pay_bank_account'])) $errors['pay_bank_account'] = 'No. akaun bank hanya boleh mengandungi nombor, ruang dan sengkang (6–30 aksara).';
        if (mb_strlen($in['pay_bank_holder']) > 100) $errors['pay_bank_holder'] = 'Nama pemegang akaun terlalu panjang (maksimum 100 aksara).';
        if (!$errors && ($in['pay_bank_name'] === '') !== ($in['pay_bank_account'] === '')) $errors['pay_bank_account'] = 'Sila isi kedua-dua nama bank dan no. akaun (atau kosongkan kedua-duanya).';
    } elseif ($sec === 'notifikasi') {
        $in = ['notif_auto' => empty($_POST['notif_auto']) ? '0' : '1', 'premis_sync_auto' => empty($_POST['premis_sync_auto']) ? '0' : '1'];
    } elseif ($sec === 'keselamatan') {
        $int('otp_valid_minutes', 1, 30, 'Tempoh sah OTP mesti antara 1 dan 30 minit.');
        $int('otp_max_attempts', 3, 10, 'Had cubaan mesti antara 3 dan 10.');
        $int('otp_resend_seconds', 30, 600, 'Tempoh menunggu mesti antara 30 dan 600 saat.');
        $int('otp_max_resend', 1, 10, 'Had hantar semula mesti antara 1 dan 10.');
    }
    if (!$errors) {
        $changed = settings_save($in);
        set_flash($changed ? 'Tetapan <strong>' . e($SECTIONS[$sec][1]) . '</strong> telah berjaya disimpan.' : 'Tiada perubahan dibuat.', (bool)$changed);
        header('Location: tetapan.php?bahagian=' . $sec); exit;
    }
    foreach ($_POST as $k => $x) if (is_string($x)) $S[$k] = trim($x);   // papar semula input
}

function tf_inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function tf_err($errors, $k, $default = '') {
    return isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : ($default ? '<div class="invalid-feedback">' . e($default) . '</div>' : '');
}
$logoReady = is_file(BASE_PATH . '/' . LOGO_PATH);

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Tetapan Sistem', 'Konfigurasi umum, kadar sewa dan identiti korporat.'); ?>

<?= flash() ?>

<div class="row g-4">
    <div class="col-lg-3">
        <div class="card-mbas">
            <nav class="settings-nav">
                <?php foreach ($SECTIONS as $k => [$icon, $label]): ?>
                    <a href="tetapan.php?bahagian=<?= $k ?>"<?= $sec === $k ? ' class="active" aria-current="page"' : '' ?>><i class="bi <?= $icon ?>"></i> <?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>

    <div class="col-lg-9">
    <?php if ($sec === 'sandaran'):
        $dir = BASE_PATH . '/database/backup';
        $files = is_dir($dir) ? glob($dir . '/*.sql') : [];
        usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a)); ?>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Sandaran Data</h2><div class="sub">Fail sandaran pangkalan data dalam folder <code>database/backup/</code></div></div></div>
            <div class="card-body-mbas">
                <div class="alert-mbas mb-3"><i class="bi bi-shield-lock"></i><div>Fail sandaran mengandungi maklumat sulit (termasuk hash kata laluan). Ia tidak boleh dimuat turun melalui web dan tidak dimasukkan ke GitHub. Sandaran baharu dibuat oleh pentadbir pelayan menggunakan <code>mysqldump</code>.</div></div>
                <div class="table-responsive">
                    <table class="table table-mbas mb-0">
                        <thead><tr><th>Nama Fail</th><th class="text-end">Saiz</th><th>Tarikh Dibuat</th></tr></thead>
                        <tbody>
                        <?php if (!$files): ?><tr class="table-empty"><td colspan="3">Tiada fail sandaran dijumpai.</td></tr><?php endif; ?>
                        <?php foreach ($files as $fp): ?>
                            <tr><td class="mono small"><?= e(basename($fp)) ?></td><td class="text-end small"><?= number_format(filesize($fp) / 1024, 1) ?> KB</td><td class="small"><?= date('d/m/Y H:i', filemtime($fp)) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php else: ?>
        <form class="needs-validation" method="post" action="tetapan.php?bahagian=<?= $sec ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="bahagian" value="<?= $sec ?>">
        <?php if ($sec === 'organisasi'): ?>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Maklumat Organisasi</h2><div class="sub">Dipaparkan pada resit, laporan dan notis rasmi</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-8"><label class="form-label" for="t-name">Nama Organisasi <span class="req">*</span></label><input class="form-control<?= tf_inv($errors, 'org_name') ?>" id="t-name" name="org_name" value="<?= e($v('org_name', ORG_NAME)) ?>" required maxlength="150"><?= tf_err($errors, 'org_name', 'Nama organisasi diperlukan.') ?></div>
                    <div class="col-md-4"><label class="form-label" for="t-short">Singkatan <span class="req">*</span></label><input class="form-control<?= tf_inv($errors, 'org_short') ?>" id="t-short" name="org_short" value="<?= e($v('org_short', 'MBAS')) ?>" required maxlength="10"><?= tf_err($errors, 'org_short', 'Singkatan diperlukan.') ?></div>
                    <div class="col-12"><label class="form-label" for="t-addr">Alamat</label><textarea class="form-control<?= tf_inv($errors, 'org_address') ?>" id="t-addr" name="org_address" rows="2" maxlength="255" placeholder="Alamat rasmi MBAS"><?= e($v('org_address')) ?></textarea><?= tf_err($errors, 'org_address') ?></div>
                    <div class="col-md-4"><label class="form-label" for="t-phone">No. Telefon</label><input class="form-control<?= tf_inv($errors, 'org_phone') ?>" id="t-phone" name="org_phone" value="<?= e($v('org_phone')) ?>" placeholder="04-xxx xxxx" maxlength="20"><?= tf_err($errors, 'org_phone') ?></div>
                    <div class="col-md-4"><label class="form-label" for="t-email">E-mel</label><input type="email" class="form-control<?= tf_inv($errors, 'org_email') ?>" id="t-email" name="org_email" value="<?= e($v('org_email')) ?>" placeholder="contoh@mbas.gov.my" maxlength="150"><?= tf_err($errors, 'org_email', 'Format e-mel tidak sah.') ?></div>
                    <div class="col-md-4"><label class="form-label" for="t-web">Laman Web</label><input type="url" class="form-control<?= tf_inv($errors, 'org_website') ?>" id="t-web" name="org_website" value="<?= e($v('org_website')) ?>" placeholder="https://" maxlength="150"><?= tf_err($errors, 'org_website', 'Format alamat laman web tidak sah (mula dengan https://).') ?></div>
                </div>
            </div>
        </div>

        <div class="card-mbas">
            <div class="card-head"><div><h2>Identiti Korporat</h2><div class="sub">Logo rasmi dan warna korporat MBAS</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-4 align-items-center">
                    <div class="col-md-4 text-center">
                        <div class="p-4 rounded-3 d-inline-block" style="background:var(--mbas-bg);border:1px solid var(--mbas-border)"><?= mbas_logo('lg') ?></div>
                    </div>
                    <div class="col-md-8">
                        <?php if ($logoReady): ?>
                            <div class="alert-mbas"><i class="bi bi-check-circle-fill"></i><div>Logo rasmi dimuatkan daripada <code><?= LOGO_PATH ?></code>.</div></div>
                        <?php else: ?>
                            <div class="alert-mbas warn"><i class="bi bi-exclamation-circle-fill"></i><div>Logo rasmi belum tersedia. Letakkan fail logo MBAS di <code><?= LOGO_PATH ?></code>. Ruang logo sementara dipaparkan buat masa ini.</div></div>
                        <?php endif; ?>
                        <p class="small text-muted mt-3 mb-0">Logo dipaparkan mengikut nisbah dan warna asal, tanpa sebarang potongan atau pengubahsuaian.</p>
                    </div>
                </div>

                <hr style="border-color:var(--mbas-border)" class="my-4">

                <label class="form-label">Palet Warna Korporat</label>
                <div class="row g-3">
                    <?php foreach (['Primary Blue' => '#174A7E', 'Royal Blue' => '#2563A6', 'Light Blue' => '#EAF3FC', 'Background' => '#F5F8FC', 'Dark Navy' => '#102D4F', 'White' => '#FFFFFF', 'Border' => '#D8E3EF', 'Text' => '#26384A', 'Red Accent' => '#D92732', 'Yellow Accent' => '#F4C542'] as $n => $hex): ?>
                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="swatch" style="background:<?= $hex ?>"></span>
                                <div><div class="small fw-bold"><?= $n ?></div><div class="small text-muted mono"><?= $hex ?></div></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php elseif ($sec === 'kadar'): $due = (int)$v('bill_due_day', '0'); ?>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Kadar &amp; Caj</h2><div class="sub">Digunakan semasa menjana bil dan mengenakan caj lewat (andaian prototaip — tertakluk kepada pengesahan MBAS)</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="t-late">Kadar Caj Lewat (%) <span class="req">*</span></label>
                        <input class="form-control<?= tf_inv($errors, 'late_charge_percent') ?>" id="t-late" name="late_charge_percent" value="<?= e($v('late_charge_percent', '5.00')) ?>" required inputmode="decimal" pattern="\d{1,2}(\.\d{1,2})?">
                        <div class="form-text">Dikenakan sekali daripada amaun sewa bagi bil yang melepasi tarikh akhir.</div><?= tf_err($errors, 'late_charge_percent', 'Kadar caj lewat tidak sah.') ?></div>
                    <div class="col-md-6"><label class="form-label" for="t-due">Tarikh Akhir Bayaran Bil <span class="req">*</span></label>
                        <select class="form-select<?= tf_inv($errors, 'bill_due_day') ?>" id="t-due" name="bill_due_day">
                            <option value="0"<?= $due === 0 ? ' selected' : '' ?>>Hari terakhir setiap bulan</option>
                            <?php for ($d = 1; $d <= 28; $d++): ?><option value="<?= $d ?>"<?= $due === $d ? ' selected' : '' ?>>Hari ke-<?= $d ?> setiap bulan</option><?php endfor; ?>
                        </select>
                        <div class="form-text">Berkuat kuasa untuk bil yang dijana selepas tetapan disimpan.</div><?= tf_err($errors, 'bill_due_day') ?></div>
                </div>
            </div>
        </div>
        <?php elseif ($sec === 'pembayaran'): ?>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Kaedah Pembayaran</h2><div class="sub">Saluran pembayaran yang tersedia kepada pemilik premis</div></div></div>
            <div class="card-body-mbas">
                <?php foreach ([['Kaunter MBAS (tunai / cek)', 'Direkod oleh staf melalui Pembayaran Bulanan', 'Aktif'],
                                ['Pindahan Bank + muat naik bukti', 'Disahkan oleh staf melalui Pengesahan Bayaran', 'Aktif'],
                                ['FPX / DuitNow QR', 'Memerlukan perjanjian dengan penyedia gerbang pembayaran', 'Belum disambungkan']] as [$n, $d, $st]): ?>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <div><div class="small fw-semibold"><?= e($n) ?></div><div class="small text-muted"><?= e($d) ?></div></div>
                        <?= status_badge($st === 'Aktif' ? 'Aktif' : 'Menunggu') ?>
                    </div>
                <?php endforeach; ?>
                <h3 class="h6 fw-bold text-mbas mt-4 mb-3">Akaun Bank MBAS untuk Pindahan</h3>
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label" for="t-bank">Nama Bank</label><input class="form-control<?= tf_inv($errors, 'pay_bank_name') ?>" id="t-bank" name="pay_bank_name" value="<?= e($v('pay_bank_name')) ?>" maxlength="60" placeholder="cth: Bank Islam"><?= tf_err($errors, 'pay_bank_name') ?></div>
                    <div class="col-md-4"><label class="form-label" for="t-acc">No. Akaun</label><input class="form-control<?= tf_inv($errors, 'pay_bank_account') ?>" id="t-acc" name="pay_bank_account" value="<?= e($v('pay_bank_account')) ?>" maxlength="30"><?= tf_err($errors, 'pay_bank_account') ?></div>
                    <div class="col-md-4"><label class="form-label" for="t-holder">Nama Pemegang Akaun</label><input class="form-control<?= tf_inv($errors, 'pay_bank_holder') ?>" id="t-holder" name="pay_bank_holder" value="<?= e($v('pay_bank_holder')) ?>" maxlength="100"><?= tf_err($errors, 'pay_bank_holder') ?></div>
                </div>
                <div class="form-text">Dipaparkan kepada pemilik di halaman Buat Pembayaran. Sila gunakan maklumat akaun rasmi yang disahkan oleh Jabatan Kewangan MBAS.</div>
            </div>
        </div>
        <?php elseif ($sec === 'notifikasi'): ?>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Notifikasi &amp; Automasi</h2><div class="sub">Proses automatik yang dijalankan oleh sistem</div></div></div>
            <div class="card-body-mbas">
                <div class="alert-mbas warn mb-3"><i class="bi bi-exclamation-triangle-fill"></i><div>Tetapan ini memberi kesan kepada data sebenar. Pastikan ia telah diuji dan diluluskan sebelum diaktifkan pada pangkalan data utama.</div></div>
                <?php foreach (['notif_auto' => ['Notifikasi automatik dalam sistem', 'Sewaan baharu / dikemaskini, perjanjian hampir tamat, bil baharu, keputusan pengesahan bayaran dan notis tunggakan dihantar kepada pengguna berkaitan.'],
                                'premis_sync_auto' => ['Penyelarasan status premis automatik', 'Status premis (Disewa / Kosong) diselaraskan dengan sewaan aktif semasa setiap kali halaman Premis, Sewaan atau Dashboard dibuka.']] as $k => [$lbl, $desc]): ?>
                    <div class="form-check form-switch d-flex justify-content-between align-items-center ps-0 py-3 border-bottom gap-3">
                        <label class="form-check-label" for="t-<?= $k ?>"><span class="small fw-semibold d-block"><?= e($lbl) ?></span><span class="small text-muted"><?= e($desc) ?></span></label>
                        <input class="form-check-input ms-0 flex-shrink-0" type="checkbox" role="switch" id="t-<?= $k ?>" name="<?= $k ?>" value="1"<?= $v($k, '0') === '1' ? ' checked' : '' ?>>
                    </div>
                <?php endforeach; ?>
                <div class="small text-muted mt-3">Saluran SMS dan e-mel automatik belum disambungkan.</div>
            </div>
        </div>
        <?php elseif ($sec === 'keselamatan'): ?>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Keselamatan</h2><div class="sub">Kod OTP pendaftaran akaun pemilik melalui e-mel</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <?php foreach (['otp_valid_minutes' => ['Tempoh Sah OTP (minit)', 5, 1, 30], 'otp_max_attempts' => ['Had Cubaan Kod Salah', 5, 3, 10],
                                    'otp_resend_seconds' => ['Tempoh Menunggu Hantar Semula (saat)', 60, 30, 600], 'otp_max_resend' => ['Had Hantar Semula (sejam)', 3, 1, 10]] as $k => [$lbl, $def, $min, $max]): ?>
                        <div class="col-md-6"><label class="form-label" for="t-<?= $k ?>"><?= e($lbl) ?> <span class="req">*</span></label>
                            <input type="number" class="form-control<?= tf_inv($errors, $k) ?>" id="t-<?= $k ?>" name="<?= $k ?>" value="<?= e($v($k, (string)$def)) ?>" min="<?= $min ?>" max="<?= $max ?>" required>
                            <div class="form-text">Julat dibenarkan: <?= $min ?>–<?= $max ?>.</div><?= tf_err($errors, $k, "Nilai mesti antara $min dan $max.") ?></div>
                    <?php endforeach; ?>
                </div>
                <div class="small text-muted mt-3">Kata laluan pengguna disimpan menggunakan password_hash(). Syarat kata laluan: sekurang-kurangnya 8 aksara dengan huruf dan nombor.</div>
            </div>
        </div>
        <?php endif; ?>

        <div class="form-actions">
            <a href="tetapan.php?bahagian=<?= $sec ?>" class="btn btn-light-mbas">Batal</a>
            <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan Perubahan</button>
        </div>
        </form>
    <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
