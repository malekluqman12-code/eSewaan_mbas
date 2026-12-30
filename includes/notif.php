<?php
/**
 * Notifikasi pengguna (pangkalan data, jadual `notifications`).
 * Setiap pengguna hanya melihat dan mengubah notifikasi miliknya sendiri (user_id = pengguna semasa).
 * Tindakan (POST + CSRF): read, unread, read_all, open. Hanya lajur read_at dikemas kini.
 */

/** Tab → syarat SQL tetap mengikut jenis notifikasi (n = notifications). Tiada input pengguna dalam syarat ini. */
const NOTIF_TABS = [
    'semua'      => ['Semua', '1=1'],
    'belum'      => ['Belum Dibaca', 'n.read_at IS NULL'],
    'sewaan'     => ['Permohonan', "n.type LIKE 'application\\_%'"],
];
const NOTIF_PER_PAGE = 15;

/**
 * KEBENARAN PAPARAN MENGIKUT PERANAN (dua peranan sahaja)
 *  - Admin MBAS : hebahan, notifikasi permohonan dan akaun Admin miliknya (NOTIF_ADMIN_TYPES).
 *  - Pemohon    : hebahan, notifikasi akaun dan permohonan miliknya (NOTIF_OWNER_TYPES).
 *  - Peranan lain (cth. Super Admin lama, tidak boleh log masuk): tiada notifikasi dipaparkan.
 */
/* Skop Rumah Kedai: tiada pembayaran, tunggakan, resit atau pengurusan sewaan selepas kelulusan.
   Hanya jenis notifikasi di bawah dipaparkan (rekod jenis lain kekal dalam pangkalan data tetapi tidak dipaparkan). */
const NOTIF_OWNER_TYPES = ['announcement', 'account\\_%', 'application\\_%'];
const NOTIF_ADMIN_TYPES = ['announcement', 'application\\_%', 'admin\\_%', 'system\\_%'];

/** Syarat SQL tambahan (n = notifications) bagi pengguna semasa. Dibina daripada senarai tetap; tiada input pengguna. */
function notif_visible_sql()
{
    $u = current_user();
    if (!$u) return '0=1';
    if ($u['role'] === 'pemilik' || $u['role'] === 'admin') {
        $types = $u['role'] === 'pemilik' ? NOTIF_OWNER_TYPES : NOTIF_ADMIN_TYPES;
        return '(' . implode(' OR ', array_map(fn($p) => "n.type LIKE '$p'", $types)) . ')';
    }
    return '0=1';   // peranan lain tidak digunakan: tiada notifikasi
}

/** Bilangan notifikasi belum dibaca yang boleh dilihat oleh pengguna semasa (untuk loceng). */
function notif_unread_count($uid)
{
    return (int)db_value('SELECT COUNT(*) FROM notifications n WHERE n.user_id = ? AND n.read_at IS NULL AND ' . notif_visible_sql(), [(int)$uid]);
}

/** Ikon & warna ikut jenis notifikasi yang masih dipaparkan (announcement, account_*, admin_*, system_*, application_*) */
function notif_icon($type)
{
    $warn = 'background:#FDF5DC;color:#8A6A00';
    $danger = 'background:#FDECEE;color:#D92732';
    $map = [
        'announcement'      => ['bi-megaphone', ''],
        'account_approved'  => ['bi-person-check', ''],
        'account_permissions' => ['bi-shield-lock', ''],
        'admin_revoke'      => ['bi-person-x', 'background:#EEF2F7;color:#5A6B7E'],
    ];
    if (isset($map[$type])) return $map[$type];
    if (strpos($type, 'admin') === 0) return ['bi-person-gear', ''];
    if ($type === 'application_approved') return ['bi-check-circle', 'background:#E6F6EC;color:#1E8E4A'];
    if (in_array($type, ['application_rejected', 'application_not_approved'], true)) return ['bi-x-circle', $danger];
    if (strpos($type, 'application') === 0) return ['bi-clipboard-check', $warn];
    return ['bi-bell', 'background:#EEF2F7;color:#5A6B7E'];
}

/** Masa relatif (BM; diterjemah oleh kamus EN) */
function notif_time(array $n)
{
    // Umur dikira oleh MySQL (zon waktu +08:00) supaya tidak bergantung pada zon waktu PHP
    $diff = max(0, (int)$n['age']);
    $ts = strtotime($n['created_at']);
    if ($diff < 60) return 'Baru sahaja';
    if ($diff < 3600) return floor($diff / 60) . ' minit lalu';
    if ($diff < 86400) { $h = (int)floor($diff / 3600); return $h === 1 ? '1 jam lalu' : $h . ' jam lalu'; }
    if ((int)$n['days'] === 1) return 'Semalam';
    if ($diff < 7 * 86400) return max(2, (int)floor($diff / 86400)) . ' hari lalu';
    return date('d/m/Y H:i', $ts);
}

/** Pautan dalaman sahaja (cth. "permohonan-saya.php?id=11" atau "permohonan.php?id=11"); selain itu ditolak. */
function notif_safe_link($link)
{
    $link = (string)$link;
    if (!preg_match('/^[a-z0-9\-]+\.php([?#][A-Za-z0-9_=&#\-]*)?$/', $link)) return '';
    // jangan paparkan pautan ke halaman yang disekat bagi peranan semasa (cth. modul lama)
    return function_exists('akses_halaman_dibenarkan') && !akses_halaman_dibenarkan($link) ? '' : $link;
}

/** Proses tindakan POST bagi pengguna $uid, kemudian redirect semula ke $back. */
function notif_handle_post($uid, $back)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    csrf_check();
    $act = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($act === 'read_all') {
        $n = db_run('UPDATE notifications n SET n.read_at = NOW() WHERE n.user_id = ? AND n.read_at IS NULL AND ' . notif_visible_sql(), [$uid])->rowCount();
        set_flash($n ? $n . ' notifikasi telah ditanda dibaca.' : 'Tiada notifikasi belum dibaca.', (bool)$n);
    } elseif (in_array($act, ['read', 'unread', 'open'], true)) {
        $row = db_row('SELECT n.id, n.link FROM notifications n WHERE n.id = ? AND n.user_id = ? AND ' . notif_visible_sql(), [$id, $uid]);
        if (!$row) {
            set_flash('Notifikasi tidak dijumpai.', false);
        } elseif ($act === 'unread') {
            db_run('UPDATE notifications SET read_at = NULL WHERE id = ? AND user_id = ?', [$id, $uid]);
            set_flash('Notifikasi ditanda belum dibaca.');
        } else {
            db_run('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = ? AND user_id = ?', [$id, $uid]);
            if ($act === 'open' && ($to = notif_safe_link($row['link'])) !== '') { header('Location: ' . $to); exit; }
            if ($act === 'read') set_flash('Notifikasi ditanda dibaca.');
        }
    }
    header('Location: ' . $back); exit;
}

/** Senarai notifikasi pengguna bagi tab & halaman; pulangkan [rows, total, counts, page]. */
function notif_load($uid, $tab, $page)
{
    $counts = [];
    $vis = notif_visible_sql();
    foreach (NOTIF_TABS as $k => [, $cond]) {
        $counts[$k] = (int)db_value("SELECT COUNT(*) FROM notifications n WHERE n.user_id = ? AND $vis AND $cond", [$uid]);
    }
    $total = $counts[$tab];
    $pages = max(1, (int)ceil($total / NOTIF_PER_PAGE));
    $page = min(max(1, (int)$page), $pages);
    $offset = ($page - 1) * NOTIF_PER_PAGE;
    $cond = NOTIF_TABS[$tab][1];
    $rows = db()->prepare("SELECT n.id, n.type, n.title, n.message, n.link, n.read_at, n.created_at,
                                  TIMESTAMPDIFF(SECOND, n.created_at, NOW()) AS age, DATEDIFF(CURDATE(), DATE(n.created_at)) AS days
                             FROM notifications n WHERE n.user_id = ? AND $vis AND $cond
                            ORDER BY n.created_at DESC, n.id DESC LIMIT " . NOTIF_PER_PAGE . " OFFSET $offset");
    $rows->execute([$uid]);
    return [$rows->fetchAll(PDO::FETCH_ASSOC), $total, $counts, $page];
}

/** Satu baris notifikasi (reka bentuk asal) dengan menu tiga titik */
function notif_row(array $n, $self)
{
    [$icon, $style] = notif_icon($n['type']);
    $unread = $n['read_at'] === null;
    $link = notif_safe_link($n['link']);
    $form = function ($action, $label, $ico) use ($n, $self) {
        return '<li><form method="post" action="' . e($self) . '">' . csrf_field()
             . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . (int)$n['id'] . '">'
             . '<button type="submit" class="dropdown-item"><i class="bi ' . $ico . ' me-2"></i>' . e(t($label)) . '</button></form></li>';
    };
    ob_start(); ?>
    <div class="list-row" style="<?= $unread ? 'background:#F3F8FE' : '' ?>" data-notif="<?= (int)$n['id'] ?>">
        <span class="stat-icon" style="width:42px;height:42px;font-size:1.05rem;<?= $style ?>"><i class="bi <?= $icon ?>"></i></span>
        <div class="grow">
            <div class="title"><?= e($n['title']) ?> <?php if ($unread): ?><span class="badge-status badge-info ms-1">Baharu</span><?php endif; ?></div>
            <div class="meta mt-1" style="color:var(--mbas-text)"><?= e($n['message']) ?></div>
            <div class="meta mt-1"><i class="bi bi-clock me-1"></i><span title="<?= e(date('d/m/Y H:i', strtotime($n['created_at']))) ?>"><?= e(notif_time($n)) ?></span></div>
        </div>
        <div class="dropdown">
            <button class="btn-icon" type="button" title="Pilihan" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-three-dots"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <?php if ($link !== ''): ?><?= $form('open', 'Buka', 'bi-box-arrow-up-right') ?><?php endif; ?>
                <?= $unread ? $form('read', 'Tanda Dibaca', 'bi-check2') : $form('unread', 'Tanda Belum Dibaca', 'bi-envelope') ?>
            </ul>
        </div>
    </div>
    <?php return ob_get_clean();
}

/* --------------------------------------------------------------------------
 * PENJANAAN NOTIFIKASI PERMOHONAN
 * Hanya aktif jika tetapan `notif_auto` = '1' dalam jadual settings.
 * Tiada tetapan ini dalam database utama → penjanaan MATI sehingga diaktifkan.
 * ------------------------------------------------------------------------ */

/** Adakah penjanaan notifikasi automatik dihidupkan? */
function notif_auto_enabled()
{
    static $on = null;
    if ($on === null) $on = (string)db_value("SELECT setting_value FROM settings WHERE setting_key = 'notif_auto'") === '1';
    return $on;
}

function notif_send(array $uids, $type, $title, $message, $link)
{
    foreach (array_unique(array_filter(array_map('intval', $uids))) as $uid) {
        db_run('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)', [$uid, $type, $title, $message, $link]);
    }
}
