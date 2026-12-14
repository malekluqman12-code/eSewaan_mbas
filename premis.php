<?php
$PAGE = 'premis'; $TITLE = 'Pengurusan Premis';
require __DIR__ . '/includes/header.php';

$rows = [
    ['PR-0012', 'Lot G-12', 'Kedai', 'Pekan Rabu', '12 x 15 kaki', 450, 'Aktif'],
    ['PR-0013', 'Lot G-13', 'Kedai', 'Pekan Rabu', '12 x 15 kaki', 450, 'Kosong'],
    ['PR-0105', 'Gerai 07', 'Gerai Makanan', 'Medan Selera Stadium', '8 x 10 kaki', 220, 'Aktif'],
    ['PR-0106', 'Lot 3', 'Restoran', 'Medan Selera Stadium', '20 x 30 kaki', 680, 'Aktif'],
    ['PR-0231', 'Gerai 18', 'Gerai', 'Pasar Besar Alor Setar', '6 x 8 kaki', 180, 'Aktif'],
    ['PR-0232', 'Gerai 19', 'Gerai', 'Pasar Besar Alor Setar', '6 x 8 kaki', 180, 'Tidak Aktif'],
    ['PR-0410', 'Kiosk K-04', 'Kiosk', 'Dataran Bandar', '6 x 6 kaki', 150, 'Kosong'],
];
?>

<?php page_header('Pengurusan Premis', 'Senarai semua premis milik MBAS yang boleh disewa.',
    '<button class="btn btn-outline-mbas"><i class="bi bi-file-earmark-excel"></i> Eksport</button>'
  . '<button class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalPremis"><i class="bi bi-plus-lg"></i> Tambah Premis</button>'); ?>

<div class="stat-grid">
    <?= stat_card('Jumlah Premis', '1,248', 'bi-shop') ?>
    <?= stat_card('Disewa', '1,106', 'bi-house-check') ?>
    <?= stat_card('Kosong', '104', 'bi-house-dash') ?>
    <?= stat_card('Penyelenggaraan', '38', 'bi-tools', '', 'yellow') ?>
</div>

<div class="card-mbas">
    <?= filter_bar('Cari kod, nombor lot atau lokasi...', [
        'Semua Kategori' => ['Kedai', 'Gerai', 'Gerai Makanan', 'Restoran', 'Kiosk'],
        'Semua Lokasi' => ['Pekan Rabu', 'Medan Selera Stadium', 'Pasar Besar Alor Setar', 'Dataran Bandar'],
        'Semua Status' => ['Aktif', 'Kosong', 'Tidak Aktif'],
    ]) ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Kod</th><th>No. Lot</th><th>Kategori</th><th>Lokasi</th><th>Keluasan</th><th class="text-end">Sewa / Bulan</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$kod, $lot, $kat, $lok, $luas, $sewa, $st]): ?>
                <tr>
                    <td class="mono"><?= $kod ?></td>
                    <td class="cell-main"><?= e($lot) ?></td>
                    <td><?= e($kat) ?></td>
                    <td><i class="bi bi-geo-alt text-mbas me-1"></i><?= e($lok) ?></td>
                    <td class="text-muted"><?= e($luas) ?></td>
                    <td class="text-end fw-bold"><?= rm($sewa) ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td><?= row_actions() ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '1,248') ?>
</div>

<!-- Modal tambah premis -->
<div class="modal fade" id="modalPremis" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content needs-validation" novalidate data-demo-save="Premis baharu telah berjaya didaftarkan." data-reset>
            <div class="modal-header">
                <h5 class="modal-title">Tambah Premis Baharu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">No. Lot <span class="req">*</span></label><input class="form-control" placeholder="cth: Lot G-14" required maxlength="40"><div class="invalid-feedback">Sila masukkan No. Lot.</div></div>
                    <div class="col-md-6"><label class="form-label">Kategori <span class="req">*</span></label><select class="form-select" required><option value="">— Pilih kategori —</option><option>Kedai</option><option>Gerai</option><option>Restoran</option><option>Kiosk</option></select><div class="invalid-feedback">Sila pilih kategori.</div></div>
                    <div class="col-md-6"><label class="form-label">Lokasi <span class="req">*</span></label><select class="form-select" required><option value="">— Pilih lokasi —</option><option>Pekan Rabu</option><option>Medan Selera Stadium</option><option>Pasar Besar Alor Setar</option></select><div class="invalid-feedback">Sila pilih lokasi.</div></div>
                    <div class="col-md-6"><label class="form-label">Keluasan</label><input class="form-control" placeholder="cth: 12 x 15 kaki"></div>
                    <div class="col-md-6"><label class="form-label">Kadar Sewa Bulanan (RM) <span class="req">*</span></label><input type="number" class="form-control" placeholder="0.00" min="1" step="0.01" required><div class="invalid-feedback">Sila masukkan kadar sewa yang sah.</div></div>
                    <div class="col-md-6"><label class="form-label">Status</label><select class="form-select"><option>Kosong</option><option>Aktif</option><option>Tidak Aktif</option></select></div>
                    <div class="col-12"><label class="form-label">Catatan</label><textarea class="form-control" rows="3"></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal" data-cancel>Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
