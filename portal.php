<?php
$PAGE = 'portal'; $TITLE = 'Dashboard'; $ALLOW = ['pemilik'];
$PAGE_CSS = ['assets/css/dash-pemohon.css?v=5'];   // gaya khusus Dashboard Pemohon sahaja
$FOOTER_MBAS = true;                                // footer rasmi navy (includes/footer.php)
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/permohonan.php';

/* ---- Dashboard Pemohon (pangkalan data, BACA SAHAJA) ----
 * Semua data dihadkan kepada pemohon yang sedang log masuk (applications.user_id = pengguna semasa).
 * Jika jadual `applications` belum dicipta (migrasi belum dijalankan), dashboard memaparkan keadaan kosong.
 */
$uid  = (int)$USER['uid'];
$sum  = permohonan_ringkasan($uid);
$apps = permohonan_terkini($uid, 5);
$fmt  = fn($n) => number_format((int)$n);
?>

<div class="dp">

<!-- A. Banner selamat datang (gambar sebenar bangunan MBAS + overlay navy) -->
<section class="dp-hero">
    <svg class="dp-hero-swoosh" viewBox="0 0 600 220" preserveAspectRatio="none" aria-hidden="true" focusable="false">
        <path d="M600,40 C520,120 400,190 220,220 L600,220 Z" fill="#1E58B4" fill-opacity=".85"/>
        <path d="M600,0 C540,100 420,180 180,220" fill="none" stroke="#F2C230" stroke-width="10"/>
        <path d="M600,70 C540,140 440,196 300,220" fill="none" stroke="#FFFFFF" stroke-opacity=".55" stroke-width="3"/>
    </svg>
    <div class="dp-hero-in">
        <span class="dp-tag"><i class="bi bi-megaphone-fill"></i> <?= e(t('Portal Pemohon')) ?></span>
        <h1><?= e(t('Selamat Datang,')) ?> <em><?= e(t('Pemohon!')) ?></em></h1>
        <p><?= e(t('Urus permohonan sewaan Rumah Kedai MBAS anda dengan mudah.')) ?></p>
    </div>
</section>

<!-- B. Ringkasan permohonan (data sebenar pemohon semasa) -->
<div class="row g-3 g-xl-4 mb-4">
    <?php foreach ([
        ['blue',   'bi-folder-fill',      'bi-file-earmark-text', 'Jumlah Permohonan', $sum['jumlah']],
        ['yellow', 'bi-hourglass-split',  'bi-clock',             'Dalam Proses',      $sum['proses']],
        ['green',  'bi-check-circle-fill','bi-check-lg',          'Permohonan Lulus',  $sum['lulus']],
        ['red',    'bi-x-circle-fill',    'bi-x-lg',              'Tidak Lulus',       $sum['tidak_lulus']],
    ] as [$tone, $ic, $wm, $label, $n]): ?>
        <div class="col-6 col-xl-3">
            <div class="dp-stat dp-<?= $tone ?>">
                <span class="dp-stat-ic"><i class="bi <?= $ic ?>"></i></span>
                <div class="dp-stat-txt">
                    <span class="dp-stat-label"><?= e(t($label)) ?></span>
                    <span class="dp-stat-num"><?= $fmt($n) ?></span>
                </div>
                <i class="bi <?= $wm ?> dp-stat-wm" aria-hidden="true"></i>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- C. Tindakan pantas -->
<section class="dp-card mb-4">
    <h2 class="dp-title"><i class="bi bi-lightning-charge-fill dp-title-gold"></i> <?= e(t('Tindakan Pantas')) ?></h2>
    <div class="row g-3">
        <?php foreach ([
            ['bi-file-earmark-plus-fill', 'Mohon Sewaan Baharu', 'Isi borang dan hantar dokumen sokongan', 'permohonan-baharu.php'],
            ['bi-search', 'Cari Rumah Kedai Kosong', 'Lihat lot Rumah Kedai yang masih kosong', 'cari-lot.php'],
            ['bi-clipboard-check-fill', 'Semak Status Permohonan', 'Pantau status dan keputusan permohonan', 'permohonan-saya.php'],
        ] as [$ic, $label, $desc, $href]): ?>
            <div class="col-md-4">
                <a href="<?= $href ?>" class="dp-action">
                    <span class="dp-action-ic"><i class="bi <?= $ic ?>"></i></span>
                    <span class="dp-action-txt"><strong><?= e(t($label)) ?></strong><small><?= e(t($desc)) ?></small></span>
                    <span class="dp-action-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="row g-4">
    <!-- D. Permohonan terkini (pemohon semasa sahaja) -->
    <div class="col-xl-8">
        <section class="dp-card h-100">
            <div class="dp-card-head">
                <div>
                    <h2 class="dp-title"><i class="bi bi-calendar3"></i> <?= e(t('Permohonan Terkini')) ?></h2>
                    <p class="dp-sub"><?= e(t('Senarai permohonan anda akan dipaparkan di sini.')) ?></p>
                </div>
                <?php if ($apps): ?><a href="permohonan-saya.php" class="btn btn-light-mbas btn-sm"><?= e(t('Lihat Semua')) ?></a><?php endif; ?>
            </div>
            <?php if (!$apps): ?>
                <div class="dp-empty">
                    <span class="dp-empty-ic"><i class="bi bi-file-earmark-text"></i><i class="bi bi-search"></i></span>
                    <h3><?= e(t('Tiada permohonan buat masa ini.')) ?></h3>
                    <a href="permohonan-baharu.php" class="btn btn-mbas btn-sm"><i class="bi bi-file-earmark-plus"></i> <?= e(t('Mohon Sewaan Baharu')) ?></a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-mbas dp-table mb-0">
                        <thead><tr>
                            <th><?= e(t('No. Rujukan')) ?></th><th><?= e(t('Lokasi Rumah Kedai')) ?></th>
                            <th><?= e(t('Tarikh Permohonan')) ?></th><th><?= e(t('Status')) ?></th><th class="text-end"><?= e(t('Tindakan')) ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($apps as $a): ?>
                            <tr>
                                <td class="mono fw-semibold"><?= e($a['ref_no']) ?></td>
                                <td><?= $a['location'] !== null
                                        ? e($a['location']) . '<div class="cell-sub">' . e($a['lot_no']) . ' · ' . e($a['premise_code']) . '</div>'
                                        : '—' ?></td>
                                <td><?= date('d/m/Y', strtotime($a['created_at'])) ?></td>
                                <td><?= permohonan_badge($a['status']) ?></td>
                                <td class="text-end"><a href="permohonan-saya.php?id=<?= (int)$a['id'] ?>" class="btn btn-outline-mbas btn-sm"><i class="bi bi-eye"></i> <?= e(t('Lihat Butiran')) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- E. Panduan pengguna -->
    <div class="col-xl-4">
        <section class="dp-card dp-guide h-100">
            <h2 class="dp-title"><i class="bi bi-info-circle-fill dp-title-blue"></i> <?= e(t('Panduan Pengguna')) ?></h2>
            <ol class="dp-steps">
                <li><span>1</span><?= e(t('Mohon sewaan baharu melalui menu yang disediakan.')) ?></li>
                <li><span>2</span><?= e(t('Semak status permohonan secara berkala.')) ?></li>
                <li><span>3</span><?= e(t('Hubungi kaunter MBAS jika memerlukan bantuan.')) ?></li>
            </ol>
            <p class="dp-guide-note"><i class="bi bi-info-circle"></i> <?= e(t('Selepas permohonan diluluskan, urusan perjanjian dan pembayaran sewa dibuat secara bersemuka di kaunter MBAS.')) ?></p>
        </section>
    </div>
</div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
