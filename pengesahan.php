<?php
$PAGE = 'pengesahan'; $TITLE = 'Pengesahan Bayaran';
require __DIR__ . '/includes/header.php';

$rows = [
    ['BK-0098', 'Butik Aisyah Collection', 'Nur Aisyah binti Hamid', 'AK-100325', 'Dis 2026', 520, 'Pindahan Bank', 'MBB 8812 4471', '10/12/2026 09:14', 'Dalam Semakan'],
    ['BK-0097', 'Kedai Kasut Hafiz', 'Hafiz bin Rahman', 'AK-100402', 'Nov – Dis 2026', 900, 'DuitNow QR', 'DN26121008511', '10/12/2026 08:51', 'Dalam Semakan'],
    ['BK-0096', 'Gerai Buah Pak Din', 'Zainuddin bin Abu', 'AK-100511', 'Okt 2026', 180, 'Pindahan Bank', 'CIMB 5503 1120', '09/12/2026 17:20', 'Dalam Semakan'],
    ['BK-0095', 'Kedai Runcit Pak Mat', 'Mohd Ahmad bin Ismail', 'AK-100312', 'Nov 2026', 450, 'Pindahan Bank', 'MBB 7721 0093', '05/11/2026 10:02', 'Diluluskan'],
    ['BK-0094', 'Warung Kopi Mak Long', 'Rohani binti Said', 'AK-100340', 'Ogo 2026', 220, 'Pindahan Bank', '—', '02/11/2026 14:45', 'Ditolak'],
];
?>

<?php page_header('Pengesahan Bayaran', 'Semak bukti pembayaran yang dimuat naik oleh pemilik premis.'); ?>

<div class="card-mbas">
    <div class="nav-tabs-mbas">
        <a href="#" class="active">Dalam Semakan <span class="nav-pill" style="background:var(--mbas-yellow);color:#5c4500">5</span></a>
        <a href="#">Diluluskan</a>
        <a href="#">Ditolak</a>
        <a href="#">Semua</a>
    </div>
    <?= filter_bar('Cari no. rujukan, akaun atau premis...', ['Semua Kaedah' => ['Pindahan Bank', 'DuitNow QR', 'Cek']]) ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Rujukan</th><th>Premis / Pemilik</th><th>Bil</th><th class="text-end">Amaun</th><th>Kaedah &amp; No. Rujukan Bank</th><th>Dihantar</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$ref, $biz, $pem, $ak, $bln, $amt, $kaedah, $bank, $masa, $st]): ?>
                <tr>
                    <td class="mono"><?= $ref ?></td>
                    <td><div class="cell-main"><?= e($biz) ?></div><div class="cell-sub"><?= e($pem) ?> · <?= $ak ?></div></td>
                    <td><?= e($bln) ?></td>
                    <td class="text-end fw-bold"><?= rm($amt) ?></td>
                    <td><div class="small fw-semibold"><?= e($kaedah) ?></div><div class="cell-sub mono"><?= e($bank) ?></div></td>
                    <td class="small text-muted"><?= $masa ?></td>
                    <td><?= status_badge($st) ?></td>
                    <td class="text-end">
                        <?php if ($st === 'Dalam Semakan'): ?>
                            <button class="btn btn-mbas btn-sm" data-bs-toggle="modal" data-bs-target="#modalSemak"><i class="bi bi-eye"></i> Semak</button>
                        <?php else: ?>
                            <button class="btn-icon" title="Lihat" data-bs-toggle="modal" data-bs-target="#modalSemak"><i class="bi bi-eye"></i></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '5') ?>
</div>

<!-- Modal semakan bukti -->
<div class="modal fade" id="modalSemak" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px;border:0">
            <div class="modal-header" style="border-color:var(--mbas-border)">
                <h5 class="modal-title fw-bold">Semakan Bukti Bayaran — BK-0098</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-4">
                    <div class="col-md-5">
                        <div class="d-grid place-items-center text-center rounded-3 p-4" style="background:var(--mbas-bg);border:1px solid var(--mbas-border);min-height:260px;display:grid;place-items:center">
                            <div><i class="bi bi-file-earmark-image text-mbas" style="font-size:3rem"></i><div class="small fw-semibold mt-2">bukti_bayaran_dis2026.jpg</div><div class="small text-muted">Pratonton fail bukti</div></div>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <dl class="info-grid mb-3">
                            <div><dt>Premis</dt><dd>Butik Aisyah Collection</dd></div>
                            <div><dt>No. Akaun</dt><dd>AK-100325</dd></div>
                            <div><dt>Bil</dt><dd>Disember 2026</dd></div>
                            <div><dt>Amaun Bil</dt><dd><?= rm(520) ?></dd></div>
                            <div><dt>Amaun Dibayar</dt><dd><?= rm(520) ?></dd></div>
                            <div><dt>Tarikh Bayar</dt><dd>09/12/2026</dd></div>
                            <div><dt>Kaedah</dt><dd>Pindahan Bank</dd></div>
                            <div><dt>Rujukan Bank</dt><dd class="mono">MBB 8812 4471</dd></div>
                        </dl>
                        <label class="form-label">Catatan Admin</label>
                        <textarea class="form-control" rows="2" placeholder="Wajib diisi jika ditolak"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="border-color:var(--mbas-border)">
                <button class="btn btn-outline-mbas" style="border-color:var(--mbas-red);color:var(--mbas-red)"><i class="bi bi-x-lg"></i> Tolak</button>
                <button class="btn btn-mbas"><i class="bi bi-check-lg"></i> Luluskan &amp; Jana Resit</button>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
