<?php
$PAGE = 'profil'; $TITLE = 'Profil Saya'; $ALLOW = ['pemilik'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/owner_data.php';
?>

<?php page_header('Profil Saya', 'Maklumat peribadi dan akaun log masuk.'); ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card-mbas text-center">
            <div class="card-body-mbas py-4">
                <span class="avatar mx-auto mb-3" style="width:72px;height:72px;font-size:1.4rem;border-radius:10px"><?= e($initials) ?></span>
                <h2 class="h5 fw-bold mb-1"><?= e($USER['name']) ?></h2>
                <div class="small text-muted mb-2"><?= e($USER['unit']) ?></div>
                <span class="role-tag role-tag-pemilik"><?= e($ROLES['pemilik']) ?></span>
                <hr style="border-color:var(--mbas-border)">
                <div class="d-flex justify-content-between small"><span class="text-muted">No. Akaun</span><strong class="mono"><?= e($USER['akaun']) ?></strong></div>
                <div class="d-flex justify-content-between small mt-2"><span class="text-muted">Berdaftar sejak</span><strong>01/01/2024</strong></div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <form class="card-mbas needs-validation" novalidate data-demo-save="Maklumat profil anda telah dikemaskini.">
            <div class="card-head"><div><h2>Maklumat Peribadi</h2><div class="sub">Nama dan No. KP hanya boleh dikemaskini di kaunter MBAS</div></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Nama Penuh</label><input class="form-control" value="<?= e($USER['name']) ?>" disabled></div>
                    <div class="col-md-6"><label class="form-label">No. Kad Pengenalan</label><input class="form-control" value="<?= e($USER['ic']) ?>" disabled></div>
                    <div class="col-md-6"><label class="form-label">No. Telefon <span class="req">*</span></label><input class="form-control" value="012-456 7890" required pattern="[0-9 +\-]{9,15}"><div class="invalid-feedback">Sila masukkan No. Telefon yang sah.</div></div>
                    <div class="col-md-6"><label class="form-label">E-mel <span class="req">*</span></label><input type="email" class="form-control" placeholder="nama@contoh.com" required><div class="invalid-feedback">Sila masukkan alamat e-mel yang sah.</div></div>
                    <div class="col-12"><label class="form-label">Alamat Surat-menyurat</label><textarea class="form-control" rows="2"></textarea></div>
                </div>
            </div>
            <div class="card-head" style="border-top:1px solid var(--mbas-border)"><div><h2>Tukar Kata Laluan</h2></div></div>
            <div class="card-body-mbas">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label">Kata Laluan Semasa</label><input type="password" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label">Kata Laluan Baharu</label><input type="password" class="form-control" minlength="8" autocomplete="new-password"><div class="form-text">Minimum 8 aksara.</div><div class="invalid-feedback">Kata laluan mestilah sekurang-kurangnya 8 aksara.</div></div>
                    <div class="col-md-4"><label class="form-label">Sahkan Kata Laluan</label><input type="password" class="form-control"></div>
                </div>
                <div class="form-actions"><button type="reset" class="btn btn-light-mbas">Batal</button><button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan Perubahan</button></div>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
