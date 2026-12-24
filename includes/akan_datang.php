<?php
/**
 * Halaman sementara "Akan datang" bagi menu Pemohon yang belum dibangunkan.
 * Sebelum require: tetapkan $PAGE, $TITLE, $AD_ICON dan $AD_DESC.
 */
$ALLOW = ['pemilik'];
require __DIR__ . '/header.php';
page_header($TITLE);
if (isset($AD_BEFORE) && is_callable($AD_BEFORE)) $AD_BEFORE();   // kandungan tambahan halaman (pilihan)
?>
<div class="card-mbas">
    <div class="empty-state">
        <i class="bi <?= e($AD_ICON) ?>"></i>
        <h2 class="h5 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Fungsi ini sedang dibangunkan')) ?></h2>
        <p class="mb-1"><?= e(t($AD_DESC)) ?></p>
        <p class="mb-4"><?= e(t('Fungsi ini akan tersedia tidak lama lagi.')) ?></p>
        <a href="portal.php" class="btn btn-mbas btn-sm"><i class="bi bi-arrow-left"></i> <?= e(t('Kembali ke Dashboard')) ?></a>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
