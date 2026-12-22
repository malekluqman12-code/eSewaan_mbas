<?php
/**
 * Notifikasi (staf): notifikasi milik pengguna yang log masuk, daripada jadual `notifications`.
 * Akses: semua staf (peti notifikasi peribadi, ditapis ikut peranan & modul). Hebahan & tetapan: modul `notifikasi`.
 * Tab (GET ?tab=): semua, belum, pembayaran, tunggakan, sewaan. Tindakan: lihat includes/notif.php.
 */
$PAGE = 'notifikasi'; $TITLE = 'Notifikasi';
$PERM = false;   // peti notifikasi peribadi: semua staf; modul `notifikasi` untuk hebahan & tetapan sahaja
require_once __DIR__ . '/includes/config.php';
require_access(STAFF);
$canManage = can('notifikasi');
require_once __DIR__ . '/includes/notif.php';

$uid = (int)current_user()['uid'];
$tab = isset(NOTIF_TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'semua';
$self = 'notifikasi.php' . ($tab !== 'semua' ? '?tab=' . $tab : '');
$isSA = is_role('superadmin');
const HEBAHAN_TARGET = ['semua' => 'Semua pengguna aktif', 'staf' => 'Semua staf MBAS', 'pemilik' => 'Semua pemilik premis'];

// Hebahan (modul notifikasi) & tetapan pemberitahuan (Super Admin) — diproses sebelum tindakan peti notifikasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['broadcast', 'notif_settings'], true)) {
    csrf_check();
    if ($_POST['action'] === 'broadcast') {
        $target = $_POST['sasaran'] ?? '';
        $title = trim((string)($_POST['tajuk'] ?? ''));
        $msg = trim((string)($_POST['mesej'] ?? ''));
        if (!$canManage) set_flash('Anda tiada kebenaran untuk menghantar hebahan.', false);
        elseif (!isset(HEBAHAN_TARGET[$target])) set_flash('Sila pilih penerima hebahan.', false);
        elseif ($title === '' || mb_strlen($title) > 150) set_flash('Tajuk hebahan diperlukan (maksimum 150 aksara).', false);
        elseif ($msg === '' || mb_strlen($msg) > 1000) set_flash('Mesej hebahan diperlukan (maksimum 1000 aksara).', false);
        else {
            $roleSql = ['semua' => "r.code IN ('superadmin', 'admin', 'pemilik')", 'staf' => "r.code IN ('superadmin', 'admin')", 'pemilik' => "r.code = 'pemilik'"][$target];
            $ids = db_run("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND u.id <> ? AND $roleSql", [$uid])->fetchAll(PDO::FETCH_COLUMN);
            db()->beginTransaction();
            notif_send($ids, 'announcement', $title, $msg, '');
            audit_log('notification.broadcast', 'notifications', null, null, ['sasaran' => $target, 'tajuk' => $title, 'penerima' => count($ids)]);
            db()->commit();
            set_flash('Hebahan <strong>' . e($title) . '</strong> telah dihantar kepada ' . count($ids) . ' pengguna (' . e(HEBAHAN_TARGET[$target]) . ').', (bool)$ids);
        }
    } else {
        require_once __DIR__ . '/includes/tetapan_lib.php';
        if (!$isSA) set_flash('Hanya Super Admin boleh mengubah tetapan pemberitahuan.', false);
        else {
            $changed = settings_save(['notif_auto' => empty($_POST['notif_auto']) ? '0' : '1']);
            set_flash($changed ? 'Tetapan pemberitahuan telah disimpan.' : 'Tiada perubahan dibuat.', (bool)$changed);
        }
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

<?php page_header('Notifikasi', 'Makluman sistem, pembayaran dan peringatan.',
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
                <form method="post" action="<?= e($self) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="notif_settings">
                    <div class="form-check form-switch d-flex justify-content-between align-items-center ps-0 py-2 border-bottom">
                        <label class="form-check-label small fw-semibold" for="ns-auto">Notifikasi automatik dalam sistem<span class="d-block fw-normal text-muted">Termasuk perjanjian hampir tamat, bil, bayaran &amp; tunggakan</span></label>
                        <input class="form-check-input ms-0 flex-shrink-0" type="checkbox" role="switch" id="ns-auto" name="notif_auto" value="1"<?= $auto ? ' checked' : '' ?><?= $isSA ? '' : ' disabled' ?>>
                    </div>
                    <?php foreach (['Peringatan tunggakan (SMS)', 'Peringatan tunggakan (E-mel)', 'Resit pembayaran (E-mel)', 'Ringkasan mingguan'] as $lbl): ?>
                        <div class="form-check form-switch d-flex justify-content-between align-items-center ps-0 py-2 border-bottom">
                            <label class="form-check-label small fw-semibold"><?= e($lbl) ?><span class="d-block fw-normal text-muted">Belum disambungkan</span></label>
                            <input class="form-check-input ms-0" type="checkbox" disabled aria-label="<?= e($lbl) ?>">
                        </div>
                    <?php endforeach; ?>
                    <?php if ($isSA): ?>
                        <button type="submit" class="btn btn-mbas w-100 mt-3"><i class="bi bi-check-lg"></i> Simpan Tetapan</button>
                    <?php else: ?>
                        <div class="small text-muted mt-3">Hanya Super Admin boleh mengubah tetapan ini.</div>
                    <?php endif; ?>
                </form>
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
