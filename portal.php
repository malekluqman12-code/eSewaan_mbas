<?php
$PAGE = 'portal'; $TITLE = 'Dashboard Saya'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';
$P = $OWNER_PREMIS;
?>

<?php page_header('Selamat datang, ' . $USER['name'], 'Ringkasan akaun sewaan premis anda bersama MBAS.'); ?>

<div class="row g-4 mb-4">
    <div class="col-xl-7">
        <div class="hero-bill h-100">
            <div class="position-relative" style="z-index:1">
                <div class="lbl">Jumlah Perlu Dibayar</div>
                <div class="amt"><?= rm($OWNER_ARREARS) ?></div>
                <span class="due"><i class="bi bi-exclamation-circle"></i> Tunggakan bil September 2026 (termasuk caj lewat)</span>
                <div class="small mt-3" style="color:rgba(255,255,255,.8)">Bukti bayaran anda bertarikh 10/12/2026 sedang disemak oleh pihak MBAS.</div>
                <div class="d-flex gap-2 flex-wrap mt-4">
                    <a href="bayar.php" class="btn btn-white"><i class="bi bi-credit-card"></i> Bayar Sekarang</a>
                    <a href="bil.php" class="btn btn-ghost"><i class="bi bi-receipt"></i> Lihat Bil</a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card-mbas h-100">
            <div class="card-head">
                <div><h2>Premis Saya</h2><div class="sub"><?= e($P['perniagaan']) ?></div></div>
                <?= status_badge('Aktif') ?>
            </div>
            <div class="card-body-mbas">
                <div class="d-flex gap-3 align-items-center mb-3">
                    <div class="stat-icon"><i class="bi bi-shop"></i></div>
                    <div><div class="fw-bold"><?= e($P['lot']) ?>, <?= e($P['lokasi']) ?></div><div class="small text-muted"><?= e($P['kategori']) ?> · <?= e($P['keluasan']) ?></div></div>
                </div>
                <dl class="info-grid mb-0">
                    <div><dt>Sewa Bulanan</dt><dd><?= rm($P['sewa']) ?></dd></div>
                    <div><dt>No. Akaun</dt><dd class="mono text-mbas"><?= e($P['akaun']) ?></dd></div>
                    <div><dt>Perjanjian Tamat</dt><dd><?= e($P['tamat']) ?></dd></div>
                    <div><dt>Status Perjanjian</dt><dd><?= status_badge($P['status']) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="stat-grid">
    <?= stat_card('Bil Seterusnya', rm(450), 'bi-calendar-event', 'Januari 2027 · akhir 31/01/2027') ?>
    <?= stat_card('Dibayar Tahun 2026', rm(4950), 'bi-check2-circle', '11 daripada 12 bulan') ?>
    <?= stat_card('Tunggakan', rm($OWNER_ARREARS), 'bi-exclamation-triangle', '1 bil tertunggak', 'red') ?>
</div>

<div class="alert-mbas warn mb-4">
    <i class="bi bi-hourglass-split"></i>
    <div>Perjanjian sewaan <strong><?= e($P['perjanjian']) ?></strong> akan tamat pada <strong><?= e($P['tamat']) ?></strong>. Sila hubungi Jabatan Penilaian &amp; Pengurusan Harta MBAS untuk pembaharuan.</div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card-mbas">
            <div class="card-head">
                <div><h2>Pembayaran Terkini</h2><div class="sub">Rekod pembayaran dan status semakan</div></div>
                <a href="sejarah-saya.php" class="btn btn-light-mbas btn-sm">Lihat Semua <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-mbas">
                    <thead><tr><th>Rujukan</th><th>Tarikh</th><th>Bil</th><th class="text-end">Amaun</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($OWNER_PAYMENTS, 0, 4) as [$no, $tkh, $bil, $kaedah, $amt, $st]): ?>
                        <tr>
                            <td class="mono"><?= $no ?></td>
                            <td class="text-muted"><?= $tkh ?></td>
                            <td><div class="cell-main"><?= e($bil) ?></div><div class="cell-sub"><?= e($kaedah) ?></div></td>
                            <td class="text-end fw-bold"><?= rm($amt) ?></td>
                            <td><?= status_badge($st) ?></td>
                            <td class="text-end"><?php if ($st === 'Berjaya'): ?><a href="resit.php" class="btn-icon" title="Resit"><i class="bi bi-receipt"></i></a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Akses Pantas</h2></div></div>
            <?php foreach ([
                ['bi-credit-card', 'Buat Pembayaran', 'FPX, DuitNow QR atau pindahan bank', 'bayar.php'],
                ['bi-cloud-upload', 'Muat Naik Bukti Bayaran', 'Untuk bayaran melalui bank', 'bayar.php#bukti'],
                ['bi-receipt', 'Resit Saya', 'Muat turun & cetak resit rasmi', 'sejarah-saya.php'],
                ['bi-person-circle', 'Kemaskini Profil', 'No. telefon & e-mel', 'profil.php'],
            ] as [$ic, $t, $m, $href]): ?>
                <a href="<?= $href ?>" class="list-row text-decoration-none" style="color:inherit">
                    <span class="stat-icon" style="width:40px;height:40px;font-size:1rem"><i class="bi <?= $ic ?>"></i></span>
                    <div class="grow"><div class="title"><?= e($t) ?></div><div class="meta"><?= e($m) ?></div></div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
