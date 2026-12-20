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
notif_handle_post($uid, $self);
[$notifs, $total, $counts, $page] = notif_load($uid, $tab, $_GET['page'] ?? 1);

require __DIR__ . '/includes/header.php';

$readAll = '<form method="post" action="' . e($self) . '" class="d-inline">' . csrf_field()
         . '<input type="hidden" name="action" value="read_all">'
         . '<button type="submit" class="btn btn-light-mbas"' . ($counts['belum'] ? '' : ' disabled') . '><i class="bi bi-check2-all"></i> Tanda Semua Dibaca</button></form>';
?>

<?php page_header('Notifikasi', 'Makluman sistem, pembayaran dan peringatan.',
    $readAll . ($canManage ? '<button class="btn btn-mbas"><i class="bi bi-megaphone"></i> Hantar Hebahan</button>' : '')); ?>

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
                <?php foreach (['Peringatan tunggakan (SMS)' => true, 'Peringatan tunggakan (E-mel)' => true, 'Resit pembayaran (E-mel)' => true, 'Perjanjian hampir tamat' => true, 'Ringkasan mingguan' => false] as $lbl => $on): ?>
                    <div class="form-check form-switch d-flex justify-content-between align-items-center ps-0 py-2 border-bottom">
                        <label class="form-check-label small fw-semibold"><?= e($lbl) ?></label>
                        <input class="form-check-input ms-0" type="checkbox" <?= $on ? 'checked' : '' ?>>
                    </div>
                <?php endforeach; ?>
                <button type="button" class="btn btn-mbas w-100 mt-3" onclick="mbasToast('Tetapan pemberitahuan telah disimpan.', true)"><i class="bi bi-check-lg"></i> Simpan Tetapan</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
