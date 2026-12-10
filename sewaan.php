<?php
$PAGE = 'sewaan'; $TITLE = 'Pengurusan Sewaan';
require __DIR__ . '/includes/header.php';

$rows = [
    ['SW-2024-0311', 'Kedai Runcit Pak Mat', 'Mohd Ahmad bin Ismail', 'Lot G-12, Pekan Rabu', '01/01/2024', '31/12/2026', 450, 'Hampir Tamat'],
    ['SW-2025-0102', 'Restoran Nasi Kandar Salmah', 'Salmah binti Yusof', 'Lot 3, Medan Selera Stadium', '01/03/2025', '28/02/2028', 680, 'Aktif'],
    ['SW-2025-0219', 'Butik Aisyah Collection', 'Nur Aisyah binti Hamid', 'Lot F-05, Pekan Rabu', '01/06/2025', '31/05/2028', 520, 'Aktif'],
    ['SW-2023-0478', 'Kedai Gunting Rambut Ali', 'Ali bin Osman', 'Gerai 18, Pasar Besar', '01/02/2023', '31/01/2026', 180, 'Tamat'],
    ['SW-2026-0012', 'Kedai Elektrik Lim', 'Lim Chee Keong', 'Lot G-20, Pekan Rabu', '—', '—', 450, 'Menunggu'],
];
?>

<?php page_header('Pengurusan Sewaan', 'Perjanjian sewaan premis, pembaharuan dan permohonan baharu.',
    '<button class="btn btn-mbas"><i class="bi bi-plus-lg"></i> Sewaan Baharu</button>'); ?>

<div class="card-mbas">
    <div class="nav-tabs-mbas">
        <a href="#" class="active">Semua <span class="chip ms-1 py-0 px-2">1,114</span></a>
        <a href="#">Aktif</a>
        <a href="#">Hampir Tamat <span class="nav-pill" style="background:var(--mbas-yellow);color:#5c4500">17</span></a>
        <a href="#">Permohonan Baharu</a>
        <a href="#">Tamat</a>
    </div>
    <?= filter_bar('Cari no. perjanjian, pemilik atau premis...', ['Semua Lokasi' => ['Pekan Rabu', 'Medan Selera Stadium', 'Pasar Besar']]) ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>No. Perjanjian</th><th>Perniagaan / Pemilik</th><th>Premis</th><th>Tempoh</th><th class="text-end">Sewa</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$no, $biz, $pem, $prem, $mula, $tamat, $sewa, $st]): ?>
                <tr>
                    <td class="mono"><?= $no ?></td>
                    <td><div class="cell-main"><?= e($biz) ?></div><div class="cell-sub"><?= e($pem) ?></div></td>
                    <td><?= e($prem) ?></td>
                    <td class="small"><?= $mula ?><br><span class="text-muted">hingga <?= $tamat ?></span></td>
                    <td class="text-end fw-bold"><?= rm($sewa) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td><?= row_actions() ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '1,114') ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
