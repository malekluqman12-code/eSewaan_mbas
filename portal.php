<?php
$PAGE = 'portal'; $TITLE = 'Dashboard'; $ALLOW = ['pemilik'];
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

<?php page_header('Selamat datang, ' . $USER['name'], t('Mohon dan pantau permohonan sewaan Rumah Kedai MBAS anda di sini.')); ?>

<!-- B. Ringkasan permohonan -->
<div class="row g-3 g-xl-4 mb-4">
    <div class="col-6 col-xl-3"><?= stat_card(t('Jumlah Permohonan'), $fmt($sum['jumlah']), 'bi-folder2-open', '', 'blue') ?></div>
    <div class="col-6 col-xl-3"><?= stat_card(t('Permohonan Dalam Proses'), $fmt($sum['proses']), 'bi-hourglass-split', '', 'yellow') ?></div>
    <div class="col-6 col-xl-3"><?= stat_card(t('Permohonan Lulus'), $fmt($sum['lulus']), 'bi-check2-circle', '', 'green') ?></div>
    <div class="col-6 col-xl-3"><?= stat_card(t('Permohonan Tidak Lulus'), $fmt($sum['tidak_lulus']), 'bi-x-circle', '', 'red') ?></div>
</div>

<!-- D. Tindakan pantas -->
<div class="card-mbas mb-4">
    <div class="card-head"><div><h2><?= e(t('Tindakan Pantas')) ?></h2></div></div>
    <div class="card-body-mbas">
        <div class="row g-3">
            <?php foreach ([
                ['bi-file-earmark-plus', 'Mohon Sewaan Baharu', 'Isi borang dan hantar dokumen sokongan', 'permohonan-baharu.php'],
                ['bi-search', 'Cari Rumah Kedai Kosong', 'Lihat lot Rumah Kedai yang masih kosong', 'cari-lot.php'],
                ['bi-clipboard-check', 'Semak Status Permohonan', 'Pantau status dan keputusan permohonan', 'permohonan-saya.php'],
            ] as [$ic, $label, $desc, $href]): ?>
                <div class="col-md-4">
                    <a href="<?= $href ?>" class="mod-tile">
                        <span class="stat-icon"><i class="bi <?= $ic ?>"></i></span>
                        <span><strong><?= e(t($label)) ?></strong><small><?= e(t($desc)) ?></small></span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- E. Senarai permohonan terkini -->
<div class="card-mbas mb-4">
    <div class="card-head">
        <div><h2><?= e(t('Permohonan Terkini')) ?></h2><div class="sub"><?= e(t('Lima permohonan terkini anda')) ?></div></div>
        <?php if ($apps): ?><a href="permohonan-saya.php" class="btn btn-light-mbas btn-sm"><?= e(t('Lihat Semua')) ?></a><?php endif; ?>
    </div>
    <?php if (!$apps): ?>
        <div class="empty-state">
            <i class="bi bi-folder2-open"></i>
            <h2 class="h6 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Anda belum mempunyai sebarang permohonan.')) ?></h2>
            <p class="mb-3"><?= e(t('Cari lot Rumah Kedai yang kosong dan hantar permohonan sewaan anda secara dalam talian.')) ?></p>
            <a href="permohonan-baharu.php" class="btn btn-mbas btn-sm"><i class="bi bi-file-earmark-plus"></i> <?= e(t('Mohon Sewaan Baharu')) ?></a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-mbas mb-0">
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
</div>

<div class="alert-mbas mb-0">
    <i class="bi bi-info-circle"></i>
    <div><?= e(t('Selepas permohonan diluluskan, urusan perjanjian dan pembayaran sewa dibuat secara bersemuka di kaunter MBAS.')) ?></div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
