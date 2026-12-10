<?php
$PAGE = 'tetapan'; $TITLE = 'Tetapan Sistem'; $ALLOW = ['superadmin'];
require __DIR__ . '/includes/header.php';
$logoReady = is_file(BASE_PATH . '/' . LOGO_PATH);
?>

<?php page_header('Tetapan Sistem', 'Konfigurasi umum, kadar sewa dan identiti korporat.'); ?>

<div class="row g-4">
    <div class="col-lg-3">
        <div class="card-mbas">
            <nav class="settings-nav">
                <a href="#" class="active"><i class="bi bi-building"></i> Maklumat Organisasi</a>
                <a href="#"><i class="bi bi-cash-coin"></i> Kadar &amp; Caj</a>
                <a href="#"><i class="bi bi-credit-card"></i> Kaedah Pembayaran</a>
                <a href="#"><i class="bi bi-bell"></i> Notifikasi</a>
                <a href="#"><i class="bi bi-shield-lock"></i> Keselamatan</a>
                <a href="#"><i class="bi bi-database"></i> Sandaran Data</a>
            </nav>
        </div>
    </div>

    <div class="col-lg-9">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Maklumat Organisasi</h2><div class="sub">Dipaparkan pada resit, laporan dan notis rasmi</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-8"><label class="form-label">Nama Organisasi</label><input class="form-control" value="<?= ORG_NAME ?>"></div>
                    <div class="col-md-4"><label class="form-label">Singkatan</label><input class="form-control" value="MBAS"></div>
                    <div class="col-12"><label class="form-label">Alamat</label><textarea class="form-control" rows="2" placeholder="Alamat rasmi MBAS"></textarea></div>
                    <div class="col-md-4"><label class="form-label">No. Telefon</label><input class="form-control" placeholder="04-xxx xxxx"></div>
                    <div class="col-md-4"><label class="form-label">E-mel</label><input type="email" class="form-control" placeholder="contoh@mbas.gov.my"></div>
                    <div class="col-md-4"><label class="form-label">Laman Web</label><input class="form-control" placeholder="https://"></div>
                </div>
            </div>
        </div>

        <div class="card-mbas">
            <div class="card-head"><div><h2>Identiti Korporat</h2><div class="sub">Logo rasmi dan warna korporat MBAS</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-4 align-items-center">
                    <div class="col-md-4 text-center">
                        <div class="p-4 rounded-3 d-inline-block" style="background:var(--mbas-bg);border:1px solid var(--mbas-border)"><?= mbas_logo('lg') ?></div>
                    </div>
                    <div class="col-md-8">
                        <?php if ($logoReady): ?>
                            <div class="alert-mbas"><i class="bi bi-check-circle-fill"></i><div>Logo rasmi dimuatkan daripada <code><?= LOGO_PATH ?></code>.</div></div>
                        <?php else: ?>
                            <div class="alert-mbas warn"><i class="bi bi-exclamation-circle-fill"></i><div>Logo rasmi belum tersedia. Letakkan fail logo MBAS di <code><?= LOGO_PATH ?></code>. Ruang logo sementara dipaparkan buat masa ini.</div></div>
                        <?php endif; ?>
                        <p class="small text-muted mt-3 mb-0">Logo dipaparkan mengikut nisbah dan warna asal, tanpa sebarang potongan atau pengubahsuaian.</p>
                    </div>
                </div>

                <hr style="border-color:var(--mbas-border)" class="my-4">

                <label class="form-label">Palet Warna Korporat</label>
                <div class="row g-3">
                    <?php foreach (['Primary Blue' => '#14569A', 'Dark Blue' => '#103B68', 'Light Blue' => '#EAF3FB', 'White' => '#FFFFFF', 'Background' => '#F5F7FA', 'Text' => '#263445', 'Red Accent' => '#D92732', 'Yellow Accent' => '#F4C542'] as $n => $hex): ?>
                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="swatch" style="background:<?= $hex ?>"></span>
                                <div><div class="small fw-bold"><?= $n ?></div><div class="small text-muted mono"><?= $hex ?></div></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <button class="btn btn-light-mbas">Batal</button>
            <button class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan Perubahan</button>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
