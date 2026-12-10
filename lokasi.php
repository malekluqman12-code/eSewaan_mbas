<?php
$PAGE = 'lokasi'; $TITLE = 'Lokasi Premis';
require __DIR__ . '/includes/header.php';

$lokasi = [
    ['Pekan Rabu', 'Jalan Tunku Ibrahim, 05000 Alor Setar', 186, 171, 'bi-building'],
    ['Medan Selera Stadium', 'Jalan Stadium, 05100 Alor Setar', 64, 58, 'bi-cup-hot'],
    ['Pasar Besar Alor Setar', 'Jalan Pasar, 05000 Alor Setar', 420, 389, 'bi-basket'],
    ['Dataran Bandar', 'Jalan Raja, 05000 Alor Setar', 32, 24, 'bi-signpost-split'],
    ['Kompleks Niaga Anak Bukit', 'Anak Bukit, 06550 Alor Setar', 118, 97, 'bi-shop-window'],
    ['Pasar Tani Mergong', 'Mergong, 05150 Alor Setar', 96, 88, 'bi-tree'],
];
?>

<?php page_header('Lokasi Premis', 'Kawasan dan kompleks premis sewaan di bawah seliaan MBAS.',
    '<button class="btn btn-mbas"><i class="bi bi-plus-lg"></i> Tambah Lokasi</button>'); ?>

<div class="card-mbas mb-4">
    <?= filter_bar('Cari nama lokasi atau alamat...', ['Semua Zon' => ['Zon Bandar', 'Zon Utara', 'Zon Selatan']]) ?>
</div>

<div class="row g-4">
    <?php foreach ($lokasi as [$nama, $alamat, $jumlah, $disewa, $icon]):
        $pct = round($disewa / $jumlah * 100); ?>
        <div class="col-md-6 col-xl-4">
            <div class="card-mbas h-100">
                <div class="card-body-mbas">
                    <div class="d-flex gap-3 align-items-start mb-3">
                        <div class="stat-icon"><i class="bi <?= $icon ?>"></i></div>
                        <div class="flex-grow-1">
                            <h3 class="h6 fw-bold mb-1"><?= e($nama) ?></h3>
                            <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($alamat) ?></div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between small mb-2">
                        <span class="text-muted">Kadar penghunian</span>
                        <strong class="text-mbas"><?= $pct ?>%</strong>
                    </div>
                    <div class="progress mb-3"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                    <div class="row text-center g-0 pt-3" style="border-top:1px solid var(--mbas-border)">
                        <div class="col"><div class="fw-bold fs-5"><?= $jumlah ?></div><div class="small text-muted">Jumlah</div></div>
                        <div class="col"><div class="fw-bold fs-5"><?= $disewa ?></div><div class="small text-muted">Disewa</div></div>
                        <div class="col"><div class="fw-bold fs-5"><?= $jumlah - $disewa ?></div><div class="small text-muted">Kosong</div></div>
                    </div>
                </div>
                <div class="d-flex gap-2 px-4 pb-4">
                    <a href="premis.php" class="btn btn-light-mbas btn-sm flex-fill">Lihat Premis</a>
                    <button class="btn-icon" title="Kemaskini"><i class="bi bi-pencil"></i></button>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
