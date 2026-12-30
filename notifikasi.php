<?php
/**
 * Notifikasi (Admin MBAS): notifikasi milik pengguna yang log masuk, daripada jadual `notifications`.
 * Akses: Admin MBAS (peti notifikasi peribadi, ditapis ikut peranan; lihat includes/notif.php).
 * Hantar Hebahan: semua Admin MBAS boleh menghantar hebahan kepada SEMUA PEMOHON aktif sahaja.
 * Tab (GET ?tab=): lihat NOTIF_TABS dalam includes/notif.php.
 */
$PAGE = 'notifikasi'; $TITLE = 'Notifikasi';
$PERM = false;   // peti notifikasi peribadi: semua Admin MBAS (tiada modul khusus diperlukan)
require_once __DIR__ . '/includes/config.php';
require_access(STAFF);
$canManage = is_role('admin');   // keputusan MBAS: semua Admin MBAS boleh menghantar hebahan kepada pemohon
require_once __DIR__ . '/includes/notif.php';

$uid = (int)current_user()['uid'];
$tab = isset(NOTIF_TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'semua';
$self = 'notifikasi.php' . ($tab !== 'semua' ? '?tab=' . $tab : '');
const HEBAHAN_TARGET = ['pemohon' => 'Semua pemohon'];

// Hantar Hebahan kepada pemohon — diproses sebelum tindakan peti notifikasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'broadcast') {
    csrf_check();
    $target = $_POST['sasaran'] ?? '';
    $title = trim((string)($_POST['tajuk'] ?? ''));
    $msg = trim((string)($_POST['mesej'] ?? ''));
    if (!$canManage) set_flash('Anda tiada kebenaran untuk menghantar hebahan.', false);
    elseif (!isset(HEBAHAN_TARGET[$target])) set_flash('Sila pilih penerima hebahan.', false);
    elseif ($title === '' || mb_strlen($title) > 150) set_flash('Tajuk hebahan diperlukan (maksimum 150 aksara).', false);
    elseif ($msg === '' || mb_strlen($msg) > 1000) set_flash('Mesej hebahan diperlukan (maksimum 1000 aksara).', false);
    else {
        // Penerima: akaun Pemohon (peranan 'pemilik') yang aktif sahaja
        $ids = db_run("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND r.code = 'pemilik'")->fetchAll(PDO::FETCH_COLUMN);
        db()->beginTransaction();
        notif_send($ids, 'announcement', $title, $msg, '');
        audit_log('notification.broadcast', 'notifications', null, null, ['sasaran' => $target, 'tajuk' => $title, 'penerima' => count($ids)]);
        db()->commit();
        set_flash('Hebahan <strong>' . e($title) . '</strong> telah dihantar kepada ' . count($ids) . ' pengguna (' . e(HEBAHAN_TARGET[$target]) . ').', (bool)$ids);
    }
    header('Location: ' . $self); exit;
}
notif_handle_post($uid, $self);
[$notifs, $total, $counts, $page] = notif_load($uid, $tab, $_GET['page'] ?? 1);

require __DIR__ . '/includes/header.php';

$readAll = '<form method="post" action="' . e($self) . '" class="d-inline">' . csrf_field()
         . '<input type="hidden" name="action" value="read_all">'
         . '<button type="submit" class="btn btn-light-mbas"' . ($counts['belum'] ? '' : ' disabled') . '><i class="bi bi-check2-all"></i> Tanda Semua Dibaca</button></form>';
?>

<?php page_header('Notifikasi', 'Makluman sistem dan permohonan sewaan Rumah Kedai.',
    $readAll . ($canManage ? '<button type="button" class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalHebahan"><i class="bi bi-megaphone"></i> Hantar Hebahan</button>' : '')); ?>

<div class="row g-4">
    <div class="col-lg-<?= $canManage ? 8 : 12 ?>">
        <div class="card-mbas">
            <div class="nav-tabs-mbas">
                <?php foreach (NOTIF_TABS as $k => [$label]): ?>
                    <a href="notifikasi.php<?= $k !== 'semua' ? '?tab=' . $k : '' ?>"<?= $tab === $k ? ' class="active" aria-current="page"' : '' ?> data-tab="<?= $k ?>"><?= e($label) ?><?php if ($k === 'belum' && $counts['belum']): ?> <span class="nav-pill"><?= (int)$counts['belum'] ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </div>
            <?php foreach ($notifs as $n) echo notif_row($n, $self); ?>
            <?php if (!$notifs): ?>
                <div class="list-row"><div class="grow text-center meta py-3"><?= $tab === 'semua' ? 'Tiada notifikasi.' : 'Tiada notifikasi dalam kategori ini.' ?></div></div>
            <?php endif; ?>
            <?php if ($total > NOTIF_PER_PAGE) echo pager_nav($total, $page, NOTIF_PER_PAGE); ?>
        </div>
    </div>

    <?php if ($canManage): ?>
    <div class="col-lg-4">
        <div class="card-mbas">
            <div class="card-head"><div><h2>Tetapan Pemberitahuan</h2><div class="sub">Saluran notifikasi automatik</div></div></div>
            <div class="card-body-mbas">
                <?php $auto = notif_auto_enabled(); ?>
                <div class="form-check form-switch d-flex justify-content-between align-items-center ps-0 py-2">
                    <label class="form-check-label small fw-semibold" for="ns-auto">Notifikasi automatik dalam sistem<span class="d-block fw-normal text-muted">Makluman status permohonan kepada pemohon</span></label>
                    <input class="form-check-input ms-0 flex-shrink-0" type="checkbox" role="switch" id="ns-auto"<?= $auto ? ' checked' : '' ?> disabled>
                </div>
                <div class="small text-muted mt-2">Tetapan ini diurus oleh pentadbir sistem MBAS.</div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
<!-- Modal Hantar Hebahan -->
<div class="modal fade" id="modalHebahan" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= e($self) ?>" class="needs-validation" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="broadcast">
                <div class="modal-header" style="border-color:var(--mbas-border)"><h5 class="modal-title fw-bold">Hantar Hebahan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body p-4">
                    <div class="mb-3"><label class="form-label" for="hb-sasaran">Penerima <span class="req">*</span></label>
                        <select class="form-select" id="hb-sasaran" name="sasaran" required><?php foreach (HEBAHAN_TARGET as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
                    <div class="mb-3"><label class="form-label" for="hb-tajuk">Tajuk <span class="req">*</span></label>
                        <input class="form-control" id="hb-tajuk" name="tajuk" required maxlength="150" placeholder="cth: Kaunter MBAS ditutup pada 1 Januari"><div class="invalid-feedback">Sila masukkan tajuk hebahan.</div></div>
                    <div><label class="form-label" for="hb-mesej">Mesej <span class="req">*</span></label>
                        <textarea class="form-control" id="hb-mesej" name="mesej" rows="4" required maxlength="1000"></textarea><div class="invalid-feedback">Sila masukkan mesej hebahan.</div></div>
                    <div class="small text-muted mt-2">Hebahan dipaparkan dalam peti notifikasi penerima.</div>
                </div>
                <div class="modal-footer" style="border-color:var(--mbas-border)"><button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-mbas"><i class="bi bi-send"></i> Hantar</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
