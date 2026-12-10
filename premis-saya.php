<?php
$PAGE = 'premis-saya'; $TITLE = 'Premis Saya'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';
$P = $OWNER_PREMIS;
?>

<?php page_header('Premis Saya', 'Maklumat premis dan perjanjian sewaan anda.'); ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card-mbas">
            <div class="card-head">
                <div class="d-flex gap-3 align-items-center">
                    <div class="stat-icon"><i class="bi bi-shop"></i></div>
                    <div><h2><?= e($P['perniagaan']) ?></h2><div class="sub"><?= e($P['lot']) ?>, <?= e($P['lokasi']) ?></div></div>
                </div>
                <?= status_badge('Aktif') ?>
            </div>
            <div class="card-body-mbas">
                <h3 class="h6 fw-bold text-mbas mb-3">Maklumat Premis</h3>
                <dl class="info-grid mb-4">
                    <div><dt>Kod Premis</dt><dd class="mono"><?= e($P['kod']) ?></dd></div>
                    <div><dt>No. Lot</dt><dd><?= e($P['lot']) ?></dd></div>
                    <div><dt>Kategori</dt><dd><?= e($P['kategori']) ?></dd></div>
                    <div><dt>Keluasan</dt><dd><?= e($P['keluasan']) ?></dd></div>
                    <div style="grid-column:1/-1"><dt>Alamat Premis</dt><dd><?= e($P['alamat']) ?></dd></div>
                </dl>
                <hr style="border-color:var(--mbas-border)">
                <h3 class="h6 fw-bold text-mbas my-3">Perjanjian Sewaan</h3>
                <dl class="info-grid mb-0">
                    <div><dt>No. Perjanjian</dt><dd class="mono"><?= e($P['perjanjian']) ?></dd></div>
                    <div><dt>No. Akaun</dt><dd class="mono"><?= e($P['akaun']) ?></dd></div>
                    <div><dt>Tarikh Mula</dt><dd><?= e($P['mula']) ?></dd></div>
                    <div><dt>Tarikh Tamat</dt><dd><?= e($P['tamat']) ?> <?= status_badge($P['status']) ?></dd></div>
                    <div><dt>Kadar Sewa Bulanan</dt><dd><?= rm($P['sewa']) ?></dd></div>
                    <div><dt>Deposit</dt><dd><?= rm($P['deposit']) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Tempoh Perjanjian</h2></div></div>
            <div class="card-body-mbas">
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted">01/01/2024</span><span class="text-muted">31/12/2026</span></div>
                <div class="progress mb-2"><div class="progress-bar" style="width:97%"></div></div>
                <div class="small"><strong>21 hari</strong> lagi sebelum perjanjian tamat.</div>
                <button class="btn btn-mbas w-100 mt-3"><i class="bi bi-arrow-repeat"></i> Mohon Pembaharuan</button>
            </div>
        </div>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Dokumen</h2></div></div>
            <?php foreach (['Perjanjian Sewaan (PDF)', 'Syarat-syarat Penyewaan', 'Lesen Perniagaan 2026'] as $d): ?>
                <div class="list-row">
                    <span class="proof-thumb" style="width:36px;height:44px;font-size:1rem"><i class="bi bi-file-earmark-pdf"></i></span>
                    <div class="grow"><div class="title"><?= e($d) ?></div></div>
                    <button class="btn-icon" title="Muat turun"><i class="bi bi-download"></i></button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
