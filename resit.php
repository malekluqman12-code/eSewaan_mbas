<?php
require_once __DIR__ . '/includes/config.php';
$ALLOW = ['superadmin', 'admin', 'pemilik'];
$PERM = ['sejarah', 'pembayaran', 'pengesahan']; // Admin perlu salah satu
$owner = user_role() === 'pemilik';
$PAGE = $owner ? 'sejarah-saya' : 'sejarah'; $TITLE = 'Resit Pembayaran'; $CRUMB = 'Resit Pembayaran';
require __DIR__ . '/includes/header.php';
?>

<?php page_header('Resit Pembayaran', 'No. Resit RS-2026-01284',
    '<a href="' . ($owner ? 'sejarah-saya.php' : 'sejarah.php') . '" class="btn btn-light-mbas"><i class="bi bi-arrow-left"></i> Kembali</a>'
  . '<button class="btn btn-mbas" onclick="window.print()"><i class="bi bi-printer"></i> Cetak Resit</button>'); ?>

<div class="doc">
    <div class="doc-header">
        <?= mbas_logo('md') ?>
        <div class="doc-org">
            <h2><?= ORG_NAME ?></h2>
            <p><?= ORG_ADDRESS ?></p>
        </div>
        <div class="doc-title">
            <h3>RESIT RASMI</h3>
            <span>RS-2026-01284</span>
        </div>
    </div>

    <div class="doc-body">
        <dl class="doc-meta">
            <div><dt>Diterima Daripada</dt><dd>Mohd Ahmad bin Ismail</dd></div>
            <div><dt>Tarikh &amp; Masa</dt><dd>10/12/2026, 10:42 pagi</dd></div>
            <div><dt>Nama Perniagaan</dt><dd>Kedai Runcit Pak Mat</dd></div>
            <div><dt>No. Akaun</dt><dd>AK-100312</dd></div>
            <div><dt>Premis</dt><dd>Lot G-12, Pekan Rabu</dd></div>
            <div><dt>Kaedah Bayaran</dt><dd>FPX (Maybank2u) — Ref. 2612104210</dd></div>
        </dl>

        <table class="table table-mbas">
            <thead><tr><th>Perkara</th><th>Tempoh</th><th class="text-end">Amaun</th></tr></thead>
            <tbody>
                <tr><td>Sewa Premis Bulanan</td><td>Disember 2026</td><td class="text-end"><?= rm(450) ?></td></tr>
                <tr><td>Caj Lewat</td><td>—</td><td class="text-end"><?= rm(0) ?></td></tr>
            </tbody>
        </table>

        <div class="doc-total">
            <div>
                <div class="small text-muted fw-semibold">JUMLAH DIBAYAR</div>
                <strong><?= rm(450) ?></strong>
                <div class="small text-muted">Ringgit Malaysia: Empat Ratus Lima Puluh Sahaja</div>
            </div>
            <span class="stamp-paid">DIBAYAR</span>
        </div>
    </div>

    <div class="doc-footer">
        <span>Resit ini dijana oleh komputer dan tidak memerlukan tandatangan.</span>
        <span>Dicetak: <?= date('d/m/Y H:i') ?></span>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
