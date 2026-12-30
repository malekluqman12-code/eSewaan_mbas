<?php
/**
 * eSewaan MBAS — konfigurasi asas & helper UI
 */

// Zon waktu Malaysia (selaras dengan sambungan MySQL: SET time_zone = '+08:00' dalam db.php)
date_default_timezone_set('Asia/Kuala_Lumpur');

define('APP_NAME', 'eSewaan MBAS');
define('ORG_NAME', 'Majlis Bandaraya Alor Setar');
// TODO: gantikan dengan alamat rasmi MBAS (dipapar pada Surat Kelulusan / Surat Tawaran)
define('ORG_ADDRESS', '[Alamat rasmi MBAS]<br>Alor Setar, Kedah Darul Aman');
define('BASE_PATH', dirname(__DIR__));
define('LOGO_PATH', 'assets/images/mbas-logo.png');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lang.php';
current_lang(); // tetapkan cookie bahasa sebelum sebarang output
i18n_start();  // mod EN: terjemah keseluruhan output halaman
require_once __DIR__ . '/akses.php';
akses_semak_halaman(); // kawalan akses pusat ikut peranan (sekat modul lama melalui URL terus)

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/**
 * Papar logo rasmi MBAS jika fail wujud. Jika tiada, papar ruang logo
 * sementara (TIDAK menjana logo rekaan).
 * $size: 'sm' | 'md' | 'lg'
 */
function mbas_logo($size = 'md', $extraClass = '')
{
    $cls = trim("mbas-logo mbas-logo-$size $extraClass");
    if (is_file(BASE_PATH . '/' . LOGO_PATH)) {
        $v = filemtime(BASE_PATH . '/' . LOGO_PATH);
        return '<img src="' . LOGO_PATH . '?v=' . $v . '" alt="Logo Rasmi ' . ORG_NAME . '" class="' . $cls . '">';
    }
    return '<div class="' . $cls . ' mbas-logo-placeholder" title="Letakkan fail logo di ' . LOGO_PATH . '">'
         . '<i class="bi bi-image"></i><span>Logo MBAS</span></div>';
}

/** Badge status yang konsisten */
function status_badge($status)
{
    $map = [
        'Aktif' => 'success', 'Dibayar' => 'success', 'Selesai' => 'success', 'Berjaya' => 'success',
        'Kosong' => 'info', 'Baharu' => 'info', 'Disewa' => 'success', 'Penyelenggaraan' => 'warning',
        'Diluluskan' => 'success', 'Ditolak' => 'danger', 'Dalam Semakan' => 'warning', 'Dijemput' => 'warning',
        'Belum Bayar' => 'warning', 'Menunggu' => 'warning', 'Hampir Tamat' => 'warning', 'Separa' => 'warning',
        'Tunggakan' => 'danger', 'Tamat' => 'danger', 'Ditamatkan' => 'danger', 'Tidak Aktif' => 'danger', 'Gagal' => 'danger', 'Kritikal' => 'danger',
    ];
    $t = $map[$status] ?? 'neutral';
    return '<span class="badge-status badge-' . $t . '">' . e($status) . '</span>';
}

function rm($n) { return 'RM ' . number_format((float)$n, 2); }

/** Pengepala halaman standard */
function page_header($title, $subtitle = '', $actions = '')
{
    global $CRUMB;
    echo '<div class="page-header">';
    echo '<div><nav class="crumb"><a href="' . home_for(user_role()) . '">' . e(t('Utama')) . '</a><i class="bi bi-chevron-right"></i><span>' . e(t($CRUMB ?? $title)) . '</span></nav>';
    echo '<h1 class="page-title">' . e(t($title)) . '</h1>';
    if ($subtitle) echo '<p class="page-subtitle">' . e($subtitle) . '</p>';
    echo '</div>';
    if ($actions) echo '<div class="page-actions">' . $actions . '</div>';
    echo '</div>';
}

/** Kad statistik */
function stat_card($label, $value, $icon, $note = '', $accent = 'blue')
{
    return '<div class="stat-card accent-' . $accent . '">'
         . '<div class="stat-icon"><i class="bi ' . $icon . '"></i></div>'
         . '<div class="stat-body"><div class="stat-label">' . e($label) . '</div>'
         . '<div class="stat-value">' . $value . '</div>'
         . ($note ? '<div class="stat-note">' . $note . '</div>' : '')
         . '</div></div>';
}

/** Butang tindakan baris jadual (paparan sahaja) */
function row_actions()
{
    return '<div class="row-actions">'
         . '<button class="btn-icon" title="Lihat"><i class="bi bi-eye"></i></button>'
         . '<button class="btn-icon" title="Kemaskini"><i class="bi bi-pencil"></i></button>'
         . '<button class="btn-icon danger" title="Padam"><i class="bi bi-trash"></i></button>'
         . '</div>';
}

/** Bar carian + penapis standard */
function filter_bar($placeholder = 'Cari...', $filters = [])
{
    $h = '<div class="filter-bar"><div class="search-box"><i class="bi bi-search"></i>'
       . '<input type="search" class="form-control" placeholder="' . e($placeholder) . '"></div>';
    foreach ($filters as $label => $opts) {
        $h .= '<select class="form-select"><option>' . e($label) . '</option>';
        foreach ($opts as $o) $h .= '<option>' . e($o) . '</option>';
        $h .= '</select>';
    }
    $h .= '<button class="btn btn-light-mbas"><i class="bi bi-funnel"></i> Tapis</button></div>';
    return $h;
}

/**
 * Pagination sebenar (pautan ?page=N, parameter GET lain dikekalkan).
 * Pulangkan HTML footer jadual yang sama gaya dengan pager().
 */
function pager_nav($total, $page, $perPage)
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, (int)$page), $pages);
    $from = $total ? ($page - 1) * $perPage + 1 : 0;
    $to = min($total, $page * $perPage);
    $url = function ($p) { $q = $_GET; $q['page'] = $p; unset($q['lang']); return '?' . e(http_build_query($q)); };
    $h = '<div class="table-footer"><span>Memaparkan ' . ($from ? $from . '–' . $to : '0') . ' daripada ' . number_format($total) . ' rekod</span>';
    if ($pages > 1) {
        $h .= '<ul class="pagination pagination-sm mb-0">';
        $h .= '<li class="page-item' . ($page <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . $url($page - 1) . '" aria-label="Sebelum"><i class="bi bi-chevron-left"></i></a></li>';
        for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++) {
            $h .= '<li class="page-item' . ($p === $page ? ' active' : '') . '"><a class="page-link" href="' . $url($p) . '">' . $p . '</a></li>';
        }
        $h .= '<li class="page-item' . ($page >= $pages ? ' disabled' : '') . '"><a class="page-link" href="' . $url($page + 1) . '" aria-label="Seterusnya"><i class="bi bi-chevron-right"></i></a></li>';
        $h .= '</ul>';
    }
    return $h . '</div>';
}

/** Pagination standard (paparan) */
function pager($shown, $total)
{
    return '<div class="table-footer"><span>Memaparkan ' . $shown . ' daripada ' . $total . ' rekod</span>'
         . '<ul class="pagination pagination-sm mb-0">'
         . '<li class="page-item disabled"><a class="page-link" href="#"><i class="bi bi-chevron-left"></i></a></li>'
         . '<li class="page-item active"><a class="page-link" href="#">1</a></li>'
         . '<li class="page-item"><a class="page-link" href="#">2</a></li>'
         . '<li class="page-item"><a class="page-link" href="#">3</a></li>'
         . '<li class="page-item"><a class="page-link" href="#"><i class="bi bi-chevron-right"></i></a></li>'
         . '</ul></div>';
}
