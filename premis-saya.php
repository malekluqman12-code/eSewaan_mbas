<?php
/**
 * Premis Saya — Portal Pemilik (pangkalan data).
 * Memaparkan sewaan pemilik yang sedang log masuk (Aktif dahulu; ?id= untuk sewaan lain miliknya).
 * POST aksi=pembaharuan (CSRF): permohonan pembaharuan → notifikasi kepada staf modul Sewaan + audit log.
 *   Disekat jika permohonan yang sama telah dihantar dalam 30 hari, atau sudah ada perjanjian baharu (Menunggu / Aktif) selepas tarikh tamat.
 * GET ?dokumen=perjanjian&id= — ringkasan perjanjian sewaan untuk dicetak / disimpan sebagai PDF.
 */
$PAGE = 'premis-saya'; $TITLE = 'Premis Saya'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/kewangan.php';

const PS_CATEGORY = ['kedai' => 'Kedai', 'gerai' => 'Gerai', 'restoran' => 'Restoran', 'kiosk' => 'Kiosk'];
const PS_STATUS = ['pending' => 'Menunggu', 'active' => 'Aktif', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan'];
$owner = kew_my_owner();
$oid = (int)($owner['id'] ?? 0);
$list = db_run("SELECT r.*, p.code, p.lot_no, p.category, p.size_desc, p.notes, l.name AS location_name,
                       DATEDIFF(r.end_date, CURDATE()) AS days_left
                  FROM rentals r JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                 WHERE r.owner_id = ?
                 ORDER BY FIELD(r.status, 'active', 'pending', 'expired', 'terminated'), r.end_date DESC", [$oid])->fetchAll();
$byId = array_column($list, null, 'id');
$R = $byId[(int)($_GET['id'] ?? $_POST['id'] ?? 0)] ?? ($list[0] ?? null);

/** Perjanjian susulan (pembaharuan) bagi premis yang sama selepas tarikh tamat sewaan ini */
function ps_followup(array $r)
{
    return db_value("SELECT agreement_no FROM rentals WHERE premise_id = ? AND owner_id = ? AND id <> ? AND status IN ('pending', 'active') AND start_date > ?
                     ORDER BY start_date LIMIT 1", [$r['premise_id'], $r['owner_id'], $r['id'], $r['start_date']]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['aksi'] ?? '') !== 'pembaharuan' || !$R) {
        set_flash('Tindakan tidak sah.', false);
    } elseif (!in_array($R['status'], ['active', 'expired'], true)) {
        set_flash('Permohonan pembaharuan hanya untuk perjanjian yang Aktif atau Tamat.', false);
    } elseif ($f = ps_followup($R)) {
        set_flash('Perjanjian baharu ' . e($f) . ' telah wujud bagi premis ini. Tiada permohonan diperlukan.', false);
    } elseif (db_value("SELECT 1 FROM audit_logs WHERE action = 'rental.renewal_request' AND table_name = 'rentals' AND record_id = ? AND created_at >= NOW() - INTERVAL 30 DAY", [$R['id']])) {
        set_flash('Permohonan pembaharuan bagi ' . e($R['agreement_no']) . ' telah dihantar dalam tempoh 30 hari lalu dan sedang diproses oleh MBAS.', false);
    } else {
        $catatan = mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 255);
        audit_log('rental.renewal_request', 'rentals', (int)$R['id'], null, ['perjanjian' => $R['agreement_no'], 'tamat' => $R['end_date'], 'catatan' => $catatan]);
        notif_send(notif_staff_ids(), 'rental_renewal', 'Permohonan pembaharuan sewaan',
            $owner['full_name'] . ' memohon pembaharuan perjanjian ' . $R['agreement_no'] . ' (' . $R['code'] . ', ' . $R['lot_no'] . ') yang tamat pada '
            . kew_date($R['end_date']) . '.' . ($catatan !== '' ? ' Catatan: ' . $catatan : ''), 'sewaan.php?q=' . $R['agreement_no']);
        set_flash('Permohonan pembaharuan bagi perjanjian <strong>' . e($R['agreement_no']) . '</strong> telah dihantar kepada MBAS. Pegawai akan menghubungi anda.');
    }
    header('Location: premis-saya.php' . ($R ? '?id=' . (int)$R['id'] : '')); exit;
}

$renewSent = $R ? db_value("SELECT MAX(created_at) FROM audit_logs WHERE action = 'rental.renewal_request' AND table_name = 'rentals' AND record_id = ? AND created_at >= NOW() - INTERVAL 30 DAY", [$R['id']]) : null;
$followup = $R ? ps_followup($R) : null;
$disp = function ($r) {
    if ($r['status'] === 'active' && $r['days_left'] <= 90) return 'Hampir Tamat';
    return PS_STATUS[$r['status']];
};

/* ---------- Ringkasan perjanjian untuk dicetak ---------- */
if ($R && ($_GET['dokumen'] ?? '') === 'perjanjian') {
    $org = kew_org(); $TITLE = 'Perjanjian ' . $R['agreement_no']; $CRUMB = 'Premis Saya';
    require __DIR__ . '/includes/header.php';
    page_header('Ringkasan Perjanjian Sewaan', 'No. Perjanjian ' . $R['agreement_no'],
        '<a href="premis-saya.php?id=' . (int)$R['id'] . '" class="btn btn-light-mbas"><i class="bi bi-arrow-left"></i> Kembali</a>'
      . '<button class="btn btn-mbas" onclick="window.print()"><i class="bi bi-printer"></i> Cetak / Simpan PDF</button>'); ?>
    <div class="doc">
        <div class="doc-header">
            <?= mbas_logo('md') ?>
            <div class="doc-org"><h2><?= e($org['name']) ?></h2><p><?= nl2br(e($org['address'])) ?></p></div>
            <div class="doc-title"><h3>PERJANJIAN SEWAAN</h3><span><?= e($R['agreement_no']) ?></span></div>
        </div>
        <div class="doc-body">
            <dl class="doc-meta">
                <div><dt>Penyewa</dt><dd><?= e($owner['full_name']) ?></dd></div>
                <div><dt>No. Akaun</dt><dd><?= e($R['account_no']) ?></dd></div>
                <div><dt>Nama Perniagaan</dt><dd><?= e($R['business_name'] ?: '—') ?></dd></div>
                <div><dt>Status</dt><dd><?= e($disp($R)) ?></dd></div>
                <div><dt>Premis</dt><dd><?= e($R['code'] . ' · ' . $R['lot_no'] . ', ' . $R['location_name']) ?></dd></div>
                <div><dt>Kategori / Keluasan</dt><dd><?= e((PS_CATEGORY[$R['category']] ?? $R['category']) . ' · ' . ($R['size_desc'] ?: '—')) ?></dd></div>
                <div><dt>Tempoh</dt><dd><?= kew_date($R['start_date']) ?> – <?= kew_date($R['end_date']) ?></dd></div>
                <div><dt>Kadar Sewa Bulanan</dt><dd><?= rm($R['monthly_rent']) ?></dd></div>
                <div><dt>Deposit</dt><dd><?= rm($R['deposit']) ?></dd></div>
            </dl>
        </div>
        <div class="doc-footer"><span>Ringkasan ini dijana oleh sistem eSewaan. Dokumen perjanjian bertandatangan disimpan oleh MBAS.</span><span>Dicetak: <?= date('d/m/Y H:i') ?></span></div>
    </div>
    <?php require __DIR__ . '/includes/footer.php'; exit;
}

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Premis Saya', 'Maklumat premis dan perjanjian sewaan anda.'); ?>

<?= flash() ?>

<?php if (!$R): ?>
    <div class="card-mbas"><div class="card-body-mbas text-center py-5 text-muted"><i class="bi bi-shop" style="font-size:2rem"></i><div class="mt-2">Tiada rekod sewaan premis bagi akaun anda. Sila hubungi MBAS jika anda mempunyai perjanjian sewaan.</div></div></div>
<?php else:
    $st = $disp($R);
    $start = strtotime($R['start_date']); $end = strtotime($R['end_date']);
    $pct = max(0, min(100, round((time() - $start) / max(1, $end - $start) * 100)));
?>
<?php if (count($list) > 1): ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach ($list as $x): ?>
            <a href="premis-saya.php?id=<?= (int)$x['id'] ?>" class="btn btn-sm <?= (int)$x['id'] === (int)$R['id'] ? 'btn-mbas' : 'btn-light-mbas' ?>"><?= e($x['code'] . ' · ' . $x['agreement_no']) ?> <span class="ms-1 small">(<?= e($disp($x)) ?>)</span></a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card-mbas">
            <div class="card-head">
                <div class="d-flex gap-3 align-items-center">
                    <div class="stat-icon"><i class="bi bi-shop"></i></div>
                    <div><h2><?= e($R['business_name'] ?: $R['code']) ?></h2><div class="sub"><?= e($R['lot_no']) ?>, <?= e($R['location_name']) ?></div></div>
                </div>
                <?= status_badge($R['status'] === 'active' ? 'Aktif' : PS_STATUS[$R['status']]) ?>
            </div>
            <div class="card-body-mbas">
                <h3 class="h6 fw-bold text-mbas mb-3">Maklumat Premis</h3>
                <dl class="info-grid mb-4">
                    <div><dt>Kod Premis</dt><dd class="mono"><?= e($R['code']) ?></dd></div>
                    <div><dt>No. Lot</dt><dd><?= e($R['lot_no']) ?></dd></div>
                    <div><dt>Kategori</dt><dd><?= e(PS_CATEGORY[$R['category']] ?? $R['category']) ?></dd></div>
                    <div><dt>Keluasan</dt><dd><?= e($R['size_desc'] ?: '—') ?></dd></div>
                    <div style="grid-column:1/-1"><dt>Alamat Premis</dt><dd><?= e($R['lot_no'] . ', ' . $R['location_name'] . ', Alor Setar') ?></dd></div>
                </dl>
                <hr style="border-color:var(--mbas-border)">
                <h3 class="h6 fw-bold text-mbas my-3">Perjanjian Sewaan</h3>
                <dl class="info-grid mb-0">
                    <div><dt>No. Perjanjian</dt><dd class="mono"><?= e($R['agreement_no']) ?></dd></div>
                    <div><dt>No. Akaun</dt><dd class="mono"><?= e($R['account_no']) ?></dd></div>
                    <div><dt>Tarikh Mula</dt><dd><?= kew_date($R['start_date']) ?></dd></div>
                    <div><dt>Tarikh Tamat</dt><dd><?= kew_date($R['end_date']) ?> <?= status_badge($st) ?></dd></div>
                    <div><dt>Kadar Sewa Bulanan</dt><dd><?= rm($R['monthly_rent']) ?></dd></div>
                    <div><dt>Deposit</dt><dd><?= rm($R['deposit']) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Tempoh Perjanjian</h2></div></div>
            <div class="card-body-mbas">
                <div class="d-flex justify-content-between small mb-2"><span class="text-muted"><?= kew_date($R['start_date']) ?></span><span class="text-muted"><?= kew_date($R['end_date']) ?></span></div>
                <div class="progress mb-2"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                <div class="small">
                    <?php if ($R['status'] === 'pending'): ?>Perjanjian sedang menunggu kelulusan MBAS.
                    <?php elseif ($R['days_left'] >= 0 && $R['status'] === 'active'): ?><strong><?= (int)$R['days_left'] ?> hari</strong> lagi sebelum perjanjian tamat.
                    <?php else: ?>Perjanjian telah tamat pada <strong><?= kew_date($R['end_date']) ?></strong>.<?php endif; ?>
                </div>
                <?php if ($followup): ?>
                    <div class="small text-success mt-3"><i class="bi bi-check-circle"></i> Perjanjian baharu <strong class="mono"><?= e($followup) ?></strong> telah didaftarkan.</div>
                <?php elseif ($renewSent): ?>
                    <button type="button" class="btn btn-light-mbas w-100 mt-3" disabled><i class="bi bi-hourglass-split"></i> Permohonan Dihantar</button>
                    <div class="small text-muted mt-2">Dihantar pada <?= kew_datetime($renewSent) ?>. MBAS akan menghubungi anda.</div>
                <?php elseif (in_array($R['status'], ['active', 'expired'], true)): ?>
                    <button type="button" class="btn btn-mbas w-100 mt-3" data-bs-toggle="modal" data-bs-target="#modalBaharu"><i class="bi bi-arrow-repeat"></i> Mohon Pembaharuan</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-mbas">
            <div class="card-head"><div><h2>Dokumen</h2></div></div>
            <div class="list-row">
                <span class="proof-thumb" style="width:36px;height:44px;font-size:1rem"><i class="bi bi-file-earmark-pdf"></i></span>
                <div class="grow"><div class="title">Perjanjian Sewaan (PDF)</div><div class="small text-muted">Ringkasan perjanjian</div></div>
                <a class="btn-icon" title="Muat turun" href="premis-saya.php?id=<?= (int)$R['id'] ?>&amp;dokumen=perjanjian"><i class="bi bi-download"></i></a>
            </div>
            <?php foreach (['Syarat-syarat Penyewaan', 'Lesen Perniagaan ' . date('Y')] as $d): ?>
                <div class="list-row">
                    <span class="proof-thumb" style="width:36px;height:44px;font-size:1rem"><i class="bi bi-file-earmark-pdf"></i></span>
                    <div class="grow"><div class="title"><?= e($d) ?></div><div class="small text-muted">Belum dimuat naik oleh MBAS</div></div>
                    <button type="button" class="btn-icon" title="Dokumen belum tersedia" disabled><i class="bi bi-download"></i></button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Modal Mohon Pembaharuan -->
<div class="modal fade" id="modalBaharu" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="premis-saya.php">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="pembaharuan">
                <input type="hidden" name="id" value="<?= (int)$R['id'] ?>">
                <div class="modal-header" style="border-color:var(--mbas-border)"><h5 class="modal-title fw-bold">Mohon Pembaharuan Sewaan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body p-4">
                    <p class="small">Permohonan pembaharuan bagi perjanjian <strong class="mono"><?= e($R['agreement_no']) ?></strong> (<?= e($R['code'] . ', ' . $R['lot_no']) ?>) yang tamat pada <strong><?= kew_date($R['end_date']) ?></strong> akan dihantar kepada pegawai MBAS.</p>
                    <label class="form-label" for="ps-cat">Catatan (pilihan)</label>
                    <textarea class="form-control" id="ps-cat" name="catatan" rows="2" maxlength="255" placeholder="Contoh: Mohon tempoh 3 tahun"></textarea>
                </div>
                <div class="modal-footer" style="border-color:var(--mbas-border)"><button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-mbas"><i class="bi bi-send"></i> Hantar Permohonan</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
