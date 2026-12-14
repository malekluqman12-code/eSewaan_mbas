<?php
/**
 * Layout atas: kawalan akses, <head>, sidebar & topbar.
 * Set sebelum include:
 *   $PAGE  — key menu aktif
 *   $TITLE — tajuk halaman
 *   $ALLOW — peranan yang dibenarkan (lalai: superadmin & admin)
 *   $PERM  — modul yang diperlukan oleh Admin (lalai: $PAGE jika ia modul)
 */
require_once __DIR__ . '/config.php';
$PAGE  = $PAGE  ?? 'dashboard';
require_access($ALLOW ?? STAFF, $PERM ?? (isset($MODULES[$PAGE]) ? $PAGE : null));

$TITLE = $TITLE ?? 'Dashboard';
$CRUMB = $CRUMB ?? $TITLE;
$USER  = current_user();
$ROLE  = $USER['role'];
$MENU  = menu_for($USER);
if ($ROLE !== 'pemilik' && can('pemilik')) { // lencana: permohonan akaun pemilik menunggu
    $nPending = count(array_filter(users_load(), fn($u) => $u['role'] === 'pemilik' && $u['status'] === 'Menunggu'));
    if ($nPending) $MENU_BADGES['pemilik'] = $nPending;
}
$isOwner = $ROLE === 'pemilik';

$words = array_values(array_filter(explode(' ', $USER['name']), fn($w) => !in_array(strtolower($w), ['bin', 'binti', 'a/l', 'a/p'])));
$initials = strtoupper(substr($words[0] ?? '', 0, 1) . substr($words[1] ?? '', 0, 1));
?>
<!doctype html>
<html lang="ms">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($TITLE) ?> | <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/mbas.css?v=9" rel="stylesheet">
    <link href="assets/css/tema-formal.css?v=2" rel="stylesheet">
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
        <button class="sidebar-close d-lg-none" data-sidebar-close aria-label="Tutup menu"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="sidebar-role">
        <i class="bi <?= $isOwner ? 'bi-shop' : ($ROLE === 'superadmin' ? 'bi-shield-lock' : 'bi-shield-check') ?>"></i>
        <?= $isOwner ? 'Portal Pemilik Premis' : 'Portal ' . e($ROLES[$ROLE]) ?>
        <?php if ($ROLE === 'admin'): ?><span class="sidebar-role-meta"><?= count($USER['perms']) ?> modul</span><?php endif; ?>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($MENU as $group => $items): ?>
            <div class="nav-group-label"><?= e($group) ?></div>
            <?php foreach ($items as $key => [$label, $icon, $href]): ?>
                <a href="<?= $href ?>" class="nav-link-mbas<?= $key === $PAGE ? ' active' : '' ?>">
                    <i class="bi <?= $icon ?>"></i><span><?= e($label) ?></span>
                    <?php if (!empty($MENU_BADGES[$key])): ?><span class="nav-pill"><?= $MENU_BADGES[$key] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <?php if ($isOwner): ?>
        <div class="sidebar-help">
            <i class="bi bi-headset"></i>
            <div><strong>Perlukan bantuan?</strong><span>Hubungi kaunter Jabatan Perbendaharaan MBAS.</span></div>
        </div>
    <?php endif; ?>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <span class="avatar"><?= e($initials) ?></span>
            <div class="su-text">
                <span class="su-name"><?= e($USER['name']) ?></span>
                <span class="su-role"><?= e($ROLES[$ROLE]) ?></span>
            </div>
        </div>
        <a href="logout.php" class="nav-link-mbas logout"><i class="bi bi-box-arrow-left"></i><span>Log Keluar</span></a>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <button class="topbar-toggle d-lg-none" data-sidebar-open aria-label="Buka menu"><i class="bi bi-list"></i></button>
        <?php if ($isOwner): ?>
            <div class="topbar-account d-none d-md-flex">
                <span class="text-muted">No. Akaun</span> <span class="mono"><?= e($USER['akaun']) ?></span>
            </div>
        <?php else: ?>
            <div class="topbar-search d-none d-md-flex">
                <i class="bi bi-search"></i>
                <input type="search" placeholder="Cari premis, pemilik atau no. akaun...">
            </div>
        <?php endif; ?>
        <div class="topbar-right">
            <span class="topbar-date d-none d-xl-inline"><i class="bi bi-calendar3"></i> <?= date('d/m/Y') ?></span>
            <?php if ($isOwner || can('notifikasi')): ?>
            <a href="<?= $isOwner ? 'notifikasi-saya.php' : 'notifikasi.php' ?>" class="topbar-icon" title="Notifikasi"><i class="bi bi-bell"></i><span class="dot"></span></a>
            <?php endif; ?>
            <div class="dropdown">
                <button class="topbar-user" data-bs-toggle="dropdown">
                    <span class="avatar"><?= e($initials) ?></span>
                    <span class="d-none d-sm-flex flex-column text-start">
                        <span class="user-name"><?= e($USER['name']) ?></span>
                        <span class="user-role"><span class="role-tag role-tag-<?= $ROLE ?>"><?= e($ROLES[$ROLE]) ?></span> <?= e($USER['unit']) ?></span>
                    </span>
                    <i class="bi bi-chevron-down small d-none d-sm-inline"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <?php if ($isOwner): ?>
                        <li><a class="dropdown-item" href="profil.php"><i class="bi bi-person"></i> Profil Saya</a></li>
                    <?php elseif ($ROLE === 'superadmin'): ?>
                        <li><a class="dropdown-item" href="pengguna.php"><i class="bi bi-person-gear"></i> Pengurusan Admin</a></li>
                        <li><a class="dropdown-item" href="tetapan.php"><i class="bi bi-gear"></i> Tetapan Sistem</a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="#"><i class="bi bi-key"></i> Tukar Kata Laluan</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-left"></i> Log Keluar</a></li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">
        <?= flash() ?>
