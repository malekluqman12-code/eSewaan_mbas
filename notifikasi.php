<?php
$PAGE = 'notifikasi'; $TITLE = 'Notifikasi';
require __DIR__ . '/includes/header.php';

$items = [
    ['bi-exclamation-octagon', 'danger', 'Tunggakan melebihi 3 bulan', 'Akaun AK-100340 (Warung Kopi Mak Long) telah tertunggak selama 5 bulan. Jumlah baki RM 1,100.00.', '10 minit lalu', true],
    ['bi-cash-coin', 'blue', 'Pembayaran diterima', 'Bayaran RM 450.00 diterima daripada Kedai Runcit Pak Mat melalui FPX.', '1 jam lalu', true],
    ['bi-hourglass-split', 'yellow', 'Perjanjian hampir tamat', 'Perjanjian SW-2024-0311 (Lot G-12, Pekan Rabu) akan tamat pada 31/12/2026.', '3 jam lalu', true],
    ['bi-file-earmark-plus', 'blue', 'Permohonan sewaan baharu', 'Lim Chee Keong memohon sewaan Lot G-20, Pekan Rabu. Menunggu semakan.', 'Semalam', false],
    ['bi-envelope-check', 'blue', 'Notis peringatan dihantar', '24 notis peringatan tunggakan telah dihantar melalui SMS dan e-mel.', 'Semalam', false],
    ['bi-gear', 'neutral', 'Kemaskini sistem', 'Kadar sewa baharu bagi Pasar Besar Alor Setar berkuat kuasa 1 Januari 2027.', '3 hari lalu', false],
];
$iconStyle = [
    'danger'  => 'background:#FDECEE;color:#D92732',
    'yellow'  => 'background:#FDF5DC;color:#8A6A00',
    'blue'    => '',
    'neutral' => 'background:#EEF2F7;color:#5A6B7E',
];
?>

<?php page_header('Notifikasi', 'Makluman sistem, pembayaran dan peringatan.',
    '<button class="btn btn-light-mbas"><i class="bi bi-check2-all"></i> Tanda Semua Dibaca</button>'
  . '<button class="btn btn-mbas"><i class="bi bi-megaphone"></i> Hantar Hebahan</button>'); ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card-mbas">
            <div class="nav-tabs-mbas">
                <a href="#" class="active">Semua</a>
                <a href="#">Belum Dibaca <span class="nav-pill">3</span></a>
                <a href="#">Pembayaran</a>
                <a href="#">Tunggakan</a>
                <a href="#">Sewaan</a>
            </div>
            <?php foreach ($items as [$icon, $tone, $title, $msg, $time, $unread]): ?>
                <div class="list-row" style="<?= $unread ? 'background:#F3F8FE' : '' ?>">
                    <span class="stat-icon" style="width:42px;height:42px;font-size:1.05rem;<?= $iconStyle[$tone] ?>"><i class="bi <?= $icon ?>"></i></span>
                    <div class="grow">
                        <div class="title"><?= e($title) ?> <?php if ($unread): ?><span class="badge-status badge-info ms-1">Baharu</span><?php endif; ?></div>
                        <div class="meta mt-1" style="color:var(--mbas-text)"><?= e($msg) ?></div>
                        <div class="meta mt-1"><i class="bi bi-clock me-1"></i><?= $time ?></div>
                    </div>
                    <button class="btn-icon" title="Pilihan"><i class="bi bi-three-dots"></i></button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Tetapan Pemberitahuan</h2><div class="sub">Saluran notifikasi automatik</div></div></div>
            <div class="card-body-mbas">
                <?php foreach (['Peringatan tunggakan (SMS)' => true, 'Peringatan tunggakan (E-mel)' => true, 'Resit pembayaran (E-mel)' => true, 'Perjanjian hampir tamat' => true, 'Ringkasan mingguan' => false] as $lbl => $on): ?>
                    <div class="form-check form-switch d-flex justify-content-between align-items-center ps-0 py-2 border-bottom">
                        <label class="form-check-label small fw-semibold"><?= e($lbl) ?></label>
                        <input class="form-check-input ms-0" type="checkbox" <?= $on ? 'checked' : '' ?>>
                    </div>
                <?php endforeach; ?>
                <button type="button" class="btn btn-mbas w-100 mt-3" onclick="mbasToast('Tetapan pemberitahuan telah disimpan.', true)"><i class="bi bi-check-lg"></i> Simpan Tetapan</button>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
