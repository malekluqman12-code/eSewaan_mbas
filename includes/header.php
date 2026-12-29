<?php
/**
 * Layout atas: kawalan akses, <head>, sidebar & topbar.
 * Set sebelum include:
 *   $PAGE  — key menu aktif
 *   $TITLE — tajuk halaman
 *   $ALLOW — peranan yang dibenarkan (lalai: STAFF = Admin MBAS)
 *   $PERM  — modul yang diperlukan oleh Admin (lalai: $PAGE jika ia modul)
 */
require_once __DIR__ . '/config.php';
$PAGE  = $PAGE  ?? 'dashboard';
$PERM = $PERM ?? (isset($MODULES[$PAGE]) ? $PAGE : null);   // false = tiada modul diperlukan
require_access($ALLOW ?? STAFF, $PERM === false ? null : $PERM);

$TITLE = $TITLE ?? 'Dashboard';
$CRUMB = $CRUMB ?? $TITLE;
$USER  = current_user();
$ROLE  = $USER['role'];
$MENU  = menu_for($USER);
if ($ROLE !== 'pemilik' && can('pemilik')) { // lencana: permohonan akaun pemilik menunggu
    $nPending = count(array_filter(users_load(), fn($u) => $u['role'] === 'pemilik' && $u['status'] === 'Menunggu'));
    if ($nPending) $MENU_BADGES['pemilik'] = $nPending;
}
// Lencana menu daripada pangkalan data (baca sahaja)
if ($ROLE !== 'pemilik' && can('pengesahan')) {
    $MENU_BADGES['pengesahan'] = (int)db_value("SELECT COUNT(*) FROM payments WHERE status IN ('pending', 'under_review')");
}
if ($ROLE !== 'pemilik' && can('tunggakan')) {
    $MENU_BADGES['tunggakan'] = (int)db_value("SELECT COUNT(DISTINCT rental_id) FROM rental_bills WHERE status IN ('unpaid', 'partial') AND due_date < CURDATE()");
}
if ($ROLE === 'admin' && can('sewaan')) {   // permohonan Rumah Kedai menunggu semakan
    $MENU_BADGES['permohonan'] = (int)db_value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications'")
        ? (int)db_value("SELECT COUNT(*) FROM applications WHERE status = 'submitted'") : 0;
}
if ($ROLE === 'pemilik') {
    $MENU_BADGES['tunggakan-saya'] = (int)db_value("SELECT COUNT(*) FROM rental_bills b JOIN rentals r ON r.id = b.rental_id JOIN owners o ON o.id = r.owner_id
                                                     WHERE o.user_id = ? AND b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE()", [(int)$USER['uid']]);
}
$isOwner = $ROLE === 'pemilik';
$roleLabel = $isOwner ? 'Pemohon' : $ROLES[$ROLE];   // peranan 'pemilik' dipaparkan sebagai Pemohon

$words = array_values(array_filter(explode(' ', $USER['name']), fn($w) => !in_array(strtolower($w), ['bin', 'binti', 'a/l', 'a/p'])));
$initials = strtoupper(substr($words[0] ?? '', 0, 1) . substr($words[1] ?? '', 0, 1));
?>
<!doctype html>
<html lang="<?= html_lang() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(t($TITLE)) ?> | <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/mbas.css?v=14" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=9" rel="stylesheet">
    <?php if ($ROLE === 'pemilik' || $ROLE === 'admin'): // Tema korporat MBAS bersama (diskop body.role-pemilik / body.role-admin) ?>
    <link href="assets/css/tema-portal.css?v=2" rel="stylesheet">
    <link href="assets/css/<?= $ROLE === 'admin' ? 'admin' : 'pemohon' ?>.css?v=9" rel="stylesheet">
    <?php endif; ?>
    <?php foreach ((array)($PAGE_CSS ?? []) as $css): // CSS khusus halaman (pilihan; cth. portal.php) ?>
    <link href="<?= e($css) ?>" rel="stylesheet">
    <?php endforeach; ?>
    <link rel="icon" type="image/png" href="assets/images/favicon.png">
</head>
<body class="app role-<?= $ROLE ?>">

<div class="sidebar-backdrop" data-sidebar-close></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-logo-wrap"><?= mbas_logo('sm') ?></div>
        <div class="brand-text">
            <span class="brand-name">eSewaan <strong>MBAS</strong></span>
            <span class="brand-org"><?= ORG_NAME ?></span>
        </div>
        <button class="sidebar-close d-lg-none" data-sidebar-close aria-label="<?= e(t('Tutup menu')) ?>"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="sidebar-role">
        <i class="bi <?= $isOwner ? 'bi-shop' : ($ROLE === 'superadmin' ? 'bi-shield-lock' : 'bi-shield-check') ?>"></i>
        <?= e(t($isOwner ? 'Portal Pemohon' : 'Portal ' . $ROLES[$ROLE])) ?>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($MENU as $group => $items): ?>
            <div class="nav-group-label"><?= e(t($group)) ?></div>
            <?php foreach ($items as $key => [$label, $icon, $href]): ?>
                <a href="<?= $href ?>" class="nav-link-mbas<?= $key === $PAGE ? ' active' : '' ?>">
                    <i class="bi <?= $icon ?>"></i><span><?= e(t($label)) ?></span>
                    <?php if (!empty($MENU_BADGES[$key])): ?><span class="nav-pill"><?= $MENU_BADGES[$key] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <?php if ($isOwner): ?>
        <div class="sidebar-help">
            <i class="bi bi-headset"></i>
            <div><strong><?= e(t('Perlukan bantuan?')) ?></strong><span><?= e(t('Hubungi kaunter MBAS untuk sebarang pertanyaan.')) ?></span></div>
        </div>
    <?php endif; ?>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="avatar"><?= e($initials) ?></span>
            <div class="su-text">
                <span class="su-name"><?= e($USER['name']) ?></span>
                <span class="su-role"><?= e(t($roleLabel)) ?></span>
            </div>
        </div>
        <form method="post" action="logout.php" class="m-0"><?= csrf_field() ?><button type="submit" class="nav-link-mbas logout"><i class="bi bi-box-arrow-left"></i><span><?= e(t('Log Keluar')) ?></span></button></form>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <button class="topbar-toggle d-lg-none" data-sidebar-open aria-label="<?= e(t('Buka menu')) ?>"><i class="bi bi-list"></i></button>
        <?php if ($isOwner): ?>
            <div class="topbar-account d-none d-md-flex">
                <span class="fw-semibold"><?= e(t('Sistem eSewaan MBAS')) ?></span>
            </div>
        <?php elseif ($ROLE === 'admin'): ?>
            <?php if (can('sewaan')): // Admin MBAS: carian permohonan sahaja ?>
            <form class="topbar-search d-none d-md-flex" action="permohonan.php" method="get" role="search">
                <i class="bi bi-search"></i>
                <input type="search" name="q" maxlength="100" value="<?= e($PAGE === 'permohonan' ? trim((string)($_GET['q'] ?? '')) : '') ?>" placeholder="<?= e(t('Cari no. rujukan, pemohon atau No. KP...')) ?>" aria-label="<?= e(t('Carian')) ?>">
            </form>
            <?php endif; ?>
        <?php else: ?>
            <form class="topbar-search d-none d-md-flex" action="carian.php" method="get" role="search">
                <i class="bi bi-search"></i>
                <input type="search" name="q" maxlength="100" value="<?= e($PAGE === 'carian' ? trim((string)($_GET['q'] ?? '')) : '') ?>" placeholder="<?= e(t('Cari premis, pemilik atau no. akaun...')) ?>" aria-label="<?= e(t('Carian')) ?>">
            </form>
        <?php endif; ?>
        <div class="topbar-right">
            <span class="topbar-date d-none d-xl-inline"><i class="bi bi-calendar3"></i> <?= date('d/m/Y') ?></span>
            <?= lang_switcher() ?>
            <?php
                // Peti notifikasi peribadi untuk semua peranan. Titik merah hanya jika ada notifikasi belum dibaca
                // yang boleh dilihat oleh pengguna semasa (ikut peranan & modul; lihat includes/notif.php).
                require_once __DIR__ . '/notif.php';
                $nUnread = notif_unread_count($USER['uid']); ?>
            <a href="<?= $isOwner ? 'notifikasi-saya.php' : 'notifikasi.php' ?>" class="topbar-icon" title="<?= e(t('Notifikasi')) ?><?= $nUnread ? ' (' . $nUnread . ')' : '' ?>"><i class="bi bi-bell"></i><?php if ($nUnread): ?><span class="dot"></span><?php endif; ?></a>
            <div class="dropdown">
                <button class="topbar-user" data-bs-toggle="dropdown">
                    <span class="avatar"><?= e($initials) ?></span>
                    <span class="d-none d-sm-flex flex-column text-start">
                        <span class="user-name"><?= e($USER['name']) ?></span>
                        <span class="user-role"><span class="role-tag role-tag-<?= $ROLE ?>"><?= e(t($roleLabel)) ?></span> <?= $isOwner ? '' : e($USER['unit']) ?></span>
                    </span>
                    <i class="bi bi-chevron-down small d-none d-sm-inline"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <?php if ($isOwner): ?>
                        <li><a class="dropdown-item" href="profil.php"><i class="bi bi-person"></i> <?= e(t('Profil Saya')) ?></a></li>
                    <?php elseif ($ROLE === 'superadmin'): ?>
                        <li><a class="dropdown-item" href="pengguna.php"><i class="bi bi-person-gear"></i> <?= e(t('Pengurusan Admin')) ?></a></li>
                        <li><a class="dropdown-item" href="tetapan.php"><i class="bi bi-gear"></i> <?= e(t('Tetapan Sistem')) ?></a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="tukar-kata-laluan.php"><i class="bi bi-key"></i> <?= e(t('Tukar Kata Laluan')) ?></a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><form method="post" action="logout.php" class="m-0"><?= csrf_field() ?><button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-left"></i> <?= e(t('Log Keluar')) ?></button></form></li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">
        <?= flash() ?>
