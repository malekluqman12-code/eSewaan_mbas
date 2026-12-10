<?php
$PAGE = 'notifikasi-saya'; $TITLE = 'Notifikasi'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';

$items = [
    ['bi-hourglass-split', 'background:#FDF5DC;color:#8A6A00', 'Bukti pembayaran diterima', 'Bukti BK-0101 bagi bil September 2026 sedang disemak oleh pihak MBAS.', '10/12/2026', true],
    ['bi-receipt', '', 'Resit pembayaran', 'Pembayaran RM 450.00 bagi bil Disember 2026 berjaya. Resit RS-2026-01284 tersedia.', '10/12/2026', true],
    ['bi-calendar-event', '', 'Bil baharu dikeluarkan', 'Bil Januari 2027 berjumlah RM 450.00 telah dikeluarkan. Tarikh akhir 31/01/2027.', '01/12/2026', false],
    ['bi-file-earmark-text', 'background:#FDF5DC;color:#8A6A00', 'Perjanjian hampir tamat', 'Perjanjian SW-2024-0311 akan tamat pada 31/12/2026. Sila mohon pembaharuan.', '01/12/2026', false],
    ['bi-x-circle', 'background:#FDECEE;color:#D92732', 'Bukti pembayaran ditolak', 'Bukti BK-0071 ditolak: gambar tidak jelas. Sila hantar semula.', '05/10/2026', false],
];
?>

<?php page_header('Notifikasi', 'Makluman berkaitan akaun sewaan anda.',
    '<button class="btn btn-light-mbas"><i class="bi bi-check2-all"></i> Tanda Semua Dibaca</button>'); ?>

<div class="card-mbas" style="max-width:860px">
    <?php foreach ($items as [$icon, $style, $title, $msg, $time, $unread]): ?>
        <div class="list-row" style="<?= $unread ? 'background:#F8FBFE' : '' ?>">
            <span class="stat-icon" style="width:42px;height:42px;font-size:1.05rem;<?= $style ?>"><i class="bi <?= $icon ?>"></i></span>
            <div class="grow">
                <div class="title"><?= e($title) ?> <?php if ($unread): ?><span class="badge-status badge-info ms-1">Baharu</span><?php endif; ?></div>
                <div class="meta mt-1" style="color:var(--mbas-text)"><?= e($msg) ?></div>
                <div class="meta mt-1"><i class="bi bi-clock me-1"></i><?= $time ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
