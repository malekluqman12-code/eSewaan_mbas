<?php
/**
 * Notifikasi (Pemohon): hanya notifikasi milik pemohon yang log masuk.
 */
$PAGE = 'notifikasi-saya'; $TITLE = 'Notifikasi'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/notif.php';

$uid = (int)current_user()['uid'];
$self = 'notifikasi-saya.php';
notif_handle_post($uid, $self);
[$notifs, $total, $counts, $page] = notif_load($uid, 'semua', $_GET['page'] ?? 1);

require __DIR__ . '/includes/header.php';
?>

<?php page_header('Notifikasi', 'Makluman berkaitan permohonan sewaan Rumah Kedai anda.',
    '<form method="post" action="' . e($self) . '" class="d-inline">' . csrf_field()
  . '<input type="hidden" name="action" value="read_all">'
  . '<button type="submit" class="btn btn-light-mbas"' . ($counts['belum'] ? '' : ' disabled') . '><i class="bi bi-check2-all"></i> Tanda Semua Dibaca</button></form>'); ?>

<div class="card-mbas" style="max-width:860px">
    <?php foreach ($notifs as $n) echo notif_row($n, $self); ?>
    <?php if (!$notifs): ?>
        <div class="list-row"><div class="grow text-center meta py-3">Tiada notifikasi.</div></div>
    <?php endif; ?>
    <?php if ($total > NOTIF_PER_PAGE) echo pager_nav($total, $page, NOTIF_PER_PAGE); ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
