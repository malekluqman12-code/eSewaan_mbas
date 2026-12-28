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
    'sewaan'     => ['Sewaan', "(n.type LIKE 'rental\\_%' OR n.type LIKE 'agreement\\_%' OR n.type LIKE 'application\\_%')"],
];
const NOTIF_PER_PAGE = 15;

/**
 * KEBENARAN PAPARAN MENGIKUT PERANAN
 *  - Super Admin: semua notifikasi miliknya.
 *  - Admin MBAS : notifikasi miliknya, kecuali jenis yang memerlukan modul yang tiada padanya
 *                 (cth. kewangan tanpa modul Pengesahan/Pembayaran/Sejarah). Jenis admin_* & system_* untuk Super Admin sahaja.
 *  - Pemilik    : hanya jenis berkaitan akaun, perjanjian, bil, bayaran & tunggakan miliknya.
 * Pola jenis (LIKE) => modul yang diperlukan Admin (salah satu). Senarai kosong = Super Admin sahaja.
 */
const NOTIF_TYPE_MODULES = [
    'rental\\_%'    => ['sewaan'],
    'agreement\\_%' => ['sewaan'],
    'application\\_%' => ['sewaan'],
    'payment\\_%'   => ['pengesahan', 'pembayaran', 'sejarah'],
    'bill\\_%'      => ['pengesahan', 'pembayaran', 'sejarah'],
    'receipt\\_%'   => ['pengesahan', 'pembayaran', 'sejarah'],
    'arrears\\_%'   => ['tunggakan'],
    'overdue%'      => ['tunggakan'],
    'owner\\_%'     => ['pemilik'],
    'premise\\_%'   => ['premis'],
    'admin\\_%'     => [],
    'system\\_%'    => [],
    'setting%'      => [],
];
/* Skop Rumah Kedai: tiada pembayaran, tunggakan, resit atau pengurusan sewaan selepas kelulusan.
   Hanya jenis notifikasi di bawah dipaparkan (rekod jenis lain kekal dalam pangkalan data tetapi tidak dipaparkan). */
const NOTIF_OWNER_TYPES = ['announcement', 'account\\_%', 'application\\_%'];
const NOTIF_ADMIN_TYPES = ['announcement', 'application\\_%', 'admin\\_%', 'system\\_%'];

/** Syarat SQL tambahan (n = notifications) bagi pengguna semasa. Dibina daripada senarai tetap; tiada input pengguna. */
function notif_visible_sql()
{
    $u = current_user();
    if (!$u) return '0=1';
    if ($u['role'] === 'superadmin') return '1=1';
    if ($u['role'] === 'pemilik' || $u['role'] === 'admin') {
        $types = $u['role'] === 'pemilik' ? NOTIF_OWNER_TYPES : NOTIF_ADMIN_TYPES;
        return '(' . implode(' OR ', array_map(fn($p) => "n.type LIKE '$p'", $types)) . ')';
    }
    $deny = [];
    foreach (NOTIF_TYPE_MODULES as $p => $mods) {
        if (!$mods || !can_any($mods)) $deny[] = "n.type NOT LIKE '$p'";
    }
    return $deny ? '(' . implode(' AND ', $deny) . ')' : '1=1';
}

/** Bilangan notifikasi belum dibaca yang boleh dilihat oleh pengguna semasa (untuk loceng). */
function notif_unread_count($uid)
{
    return (int)db_value('SELECT COUNT(*) FROM notifications n WHERE n.user_id = ? AND n.read_at IS NULL AND ' . notif_visible_sql(), [(int)$uid]);
}

/** Ikon & warna ikut jenis notifikasi */
function notif_icon($type)
{
    $warn = 'background:#FDF5DC;color:#8A6A00';
    $danger = 'background:#FDECEE;color:#D92732';
    $map = [
        'payment_review'    => ['bi-hourglass-split', $warn],
        'payment_verified'  => ['bi-receipt', ''],
        'payment_rejected'  => ['bi-x-circle', $danger],
        'bill_new'          => ['bi-calendar-event', ''],
        'announcement'      => ['bi-megaphone', ''],
        'owner_application' => ['bi-person-plus', ''],
        'account_approved'  => ['bi-person-check', ''],
        'account_permissions' => ['bi-shield-lock', ''],
        'admin_revoke'      => ['bi-person-x', 'background:#EEF2F7;color:#5A6B7E'],
    ];
    if (isset($map[$type])) return $map[$type];
    if (strpos($type, 'admin') === 0) return ['bi-person-gear', ''];
    if (strpos($type, 'arrears') === 0 || strpos($type, 'overdue') === 0) return ['bi-exclamation-octagon', $danger];
    if ($type === 'application_approved') return ['bi-check-circle', 'background:#E6F6EC;color:#1E8E4A'];
    if (in_array($type, ['application_rejected', 'application_not_approved'], true)) return ['bi-x-circle', $danger];
    if (strpos($type, 'application') === 0) return ['bi-clipboard-check', $warn];
    if (strpos($type, 'rental') === 0 || strpos($type, 'agreement') === 0) return ['bi-file-earmark-text', $warn];
    if (strpos($type, 'payment') === 0 || strpos($type, 'receipt') === 0) return ['bi-cash-coin', ''];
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

/** Pautan dalaman sahaja (cth. "pengesahan.php" atau "pemilik.php#permohonan"); selain itu ditolak. */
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
 * PENJANAAN NOTIFIKASI SEWAAN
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

/** Admin MBAS aktif dengan modul `sewaan` (kecuali $exceptUid). Super Admin tidak lagi digunakan. */
function notif_staff_ids($exceptUid = 0)
{
    return array_map('intval', db_run("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
        WHERE u.status = 'active' AND u.id <> ? AND (r.code = 'admin' AND (EXISTS (
              SELECT 1 FROM user_permissions up JOIN modules m ON m.id = up.module_id
               WHERE up.user_id = u.id AND m.code = 'sewaan')))", [(int)$exceptUid])->fetchAll(PDO::FETCH_COLUMN));
}

/** Maklumat sewaan untuk mesej, termasuk akaun portal pemilik (jika aktif). */
function notif_rental($rentalId)
{
    return db_row("SELECT r.id, r.agreement_no, r.business_name, r.status, p.code AS premise_code, p.lot_no,
                          DATE_FORMAT(r.start_date, '%d/%m/%Y') AS mula, DATE_FORMAT(r.end_date, '%d/%m/%Y') AS tamat,
                          DATE_FORMAT(r.end_date, '%Y%m%d') AS tamat_kod,
                          (SELECT u.id FROM users u WHERE u.id = o.user_id AND u.status = 'active') AS owner_uid
                     FROM rentals r JOIN premises p ON p.id = r.premise_id JOIN owners o ON o.id = r.owner_id
                    WHERE r.id = ?", [(int)$rentalId]);
}

function notif_send(array $uids, $type, $title, $message, $link)
{
    foreach (array_unique(array_filter(array_map('intval', $uids))) as $uid) {
        db_run('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)', [$uid, $type, $title, $message, $link]);
    }
}

/** Sewaan baharu didaftarkan: staf lain dimaklumkan jika ia permohonan (Menunggu); pemilik dimaklumkan. */
function notif_rental_created($rentalId)
{
    if (!notif_auto_enabled() || !($r = notif_rental($rentalId))) return;
    $me = current_user();
    $premis = $r['premise_code'] . ', ' . $r['lot_no'];
    if ($r['status'] === 'pending') {
        notif_send(notif_staff_ids($me['uid']), 'rental_application', 'Permohonan sewaan baharu',
            'Permohonan ' . $r['agreement_no'] . ' (' . $r['business_name'] . ', ' . $premis . ') didaftarkan oleh ' . $me['name'] . '. Menunggu kelulusan.',
            'sewaan.php?tab=baharu&q=' . $r['agreement_no']);
    }
    if ($r['owner_uid']) {
        notif_send([$r['owner_uid']], 'rental_status', 'Perjanjian sewaan didaftarkan',
            'Perjanjian ' . $r['agreement_no'] . ' bagi premis ' . $premis . ' telah didaftarkan dengan status ' . (SEWAAN_STATUS[$r['status']] ?? $r['status'])
            . ' (' . $r['mula'] . ' – ' . $r['tamat'] . ').', 'portal.php');
    }
}

/** Sewaan dikemaskini: pemilik dimaklumkan jika status atau tempoh berubah. */
function notif_rental_updated($rentalId, array $before, array $after)
{
    if (!notif_auto_enabled() || !($r = notif_rental($rentalId)) || !$r['owner_uid']) return;
    if (($before['status'] ?? '') !== ($after['status'] ?? '')) {
        notif_send([$r['owner_uid']], 'rental_status', 'Status perjanjian sewaan dikemaskini',
            'Status perjanjian ' . $r['agreement_no'] . ' telah ditukar kepada ' . (SEWAAN_STATUS[$after['status']] ?? $after['status']) . '.', 'portal.php');
    } elseif (($before['start_date'] ?? '') !== ($after['start_date'] ?? '') || ($before['end_date'] ?? '') !== ($after['end_date'] ?? '')) {
        notif_send([$r['owner_uid']], 'rental_status', 'Tempoh perjanjian sewaan dikemaskini',
            'Tempoh perjanjian ' . $r['agreement_no'] . ' kini ' . $r['mula'] . ' – ' . $r['tamat'] . '.', 'portal.php');
    }
}

/**
 * Peringatan sewaan hampir tamat (60 hari): sekali sahaja bagi setiap perjanjian & tarikh tamat, bagi setiap penerima.
 * Kunci pendua = (user_id, type 'rental_expiring', link yang mengandungi no. perjanjian & tarikh tamat).
 * Jika tarikh tamat dipanjangkan, peringatan baharu dijana untuk tempoh baharu.
 */
function notif_rental_expiring()
{
    if (!notif_auto_enabled()) return 0;
    // Elak dua muatan dashboard serentak menjana pendua
    if ((int)db_value("SELECT GET_LOCK('esewaan_notif_expiring', 0)") !== 1) return 0;
    $n = 0;
    try {
        $rows = db_run("SELECT r.id FROM rentals r
                         WHERE r.status = 'active' AND r.end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 60 DAY")->fetchAll(PDO::FETCH_COLUMN);
        $staff = $rows ? notif_staff_ids() : [];
        $exists = db()->prepare("SELECT 1 FROM notifications WHERE user_id = ? AND type = 'rental_expiring' AND link = ? LIMIT 1");
        foreach ($rows as $rid) {
            $r = notif_rental($rid);
            $premis = $r['premise_code'] . ', ' . $r['lot_no'];
            $targets = [];
            foreach ($staff as $uid) $targets[] = [$uid, 'sewaan.php?q=' . $r['agreement_no'] . '&tamat=' . $r['tamat_kod'],
                'Perjanjian ' . $r['agreement_no'] . ' (' . $r['business_name'] . ', ' . $premis . ') akan tamat pada ' . $r['tamat'] . '.'];
            if ($r['owner_uid']) $targets[] = [(int)$r['owner_uid'], 'portal.php?perjanjian=' . $r['agreement_no'] . '&tamat=' . $r['tamat_kod'],
                'Perjanjian sewaan anda ' . $r['agreement_no'] . ' bagi premis ' . $premis . ' akan tamat pada ' . $r['tamat'] . '. Sila hubungi MBAS untuk pembaharuan.'];
            foreach ($targets as [$uid, $link, $msg]) {
                $exists->execute([$uid, $link]);
                if ($exists->fetchColumn()) continue;
                notif_send([$uid], 'rental_expiring', 'Perjanjian hampir tamat', $msg, $link);
                $n++;
            }
        }
    } finally {
        db_value("SELECT RELEASE_LOCK('esewaan_notif_expiring')");
    }
    return $n;
}

/* --------------------------------------------------------------------------
 * AKTIVITI PENTADBIRAN (hanya jika tetapan notif_auto aktif)
 * ------------------------------------------------------------------------ */

/** Super Admin aktif (kecuali $exceptUid). */
function notif_superadmin_ids($exceptUid = 0)
{
    return array_map('intval', db_run("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
        WHERE r.code = 'superadmin' AND u.status = 'active' AND u.id <> ?", [(int)$exceptUid])->fetchAll(PDO::FETCH_COLUMN));
}

/** Aktiviti akaun Admin: dimaklumkan kepada Super Admin lain (pelaku tidak dimaklumkan). */
function notif_admin_activity($type, $title, $message, $actorUid)
{
    if (!notif_auto_enabled()) return;
    notif_send(notif_superadmin_ids($actorUid), $type, $title, $message, 'pengguna.php');
}

/** Admin yang kebenarannya diubah dimaklumkan tentang perubahan itu (notifikasi akaun miliknya sendiri). */
function notif_admin_perms_changed($adminUid, $nModules)
{
    if (!notif_auto_enabled()) return;
    notif_send([$adminUid], 'account_permissions', 'Kebenaran akses dikemaskini',
        'Kebenaran akses anda telah dikemaskini oleh Super Admin: ' . (int)$nModules . ' modul.', 'dashboard.php');
}
