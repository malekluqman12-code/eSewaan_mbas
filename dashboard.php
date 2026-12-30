<?php
/**
 * Dashboard Admin MBAS — permohonan sewaan Rumah Kedai (kandungan: includes/dash_permohonan.php).
 * Skop: Admin MBAS sahaja (STAFF = ['admin']). Dashboard Super Admin lama, notifikasi sewaan hampir tamat
 * dan penyelarasan status premis (premis_sync_all) telah dibuang dalam pembersihan Fasa 4.
 */
$PAGE = 'dashboard'; $TITLE = 'Dashboard'; $CRUMB = 'Dashboard';
require_once __DIR__ . '/includes/config.php';
require_access(STAFF);
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/dash_permohonan.php';
require __DIR__ . '/includes/footer.php';
