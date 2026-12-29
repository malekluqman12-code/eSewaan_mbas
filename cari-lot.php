<?php
/**
 * Cari Lot Rumah Kedai (Pemohon). Skop: Rumah Kedai MBAS SAHAJA.
 *  - Senarai lokasi Rumah Kedai, carian & penapis (lokasi, status), senarai lot daripada pangkalan data
 *  - ?lot=ID : butiran lot
 *  - POST aksi=pilih (CSRF): pilih lot yang Kosong / Tersedia sahaja (disemak semula di pelayan),
 *    disimpan dalam sesi untuk borang Permohonan Baharu. Tiada rekod pangkalan data diubah.
 */
$PAGE = 'cari-lot'; $TITLE = 'Cari Lot Rumah Kedai'; $ALLOW = ['pemilik'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW);
require_once __DIR__ . '/includes/rumah_kedai.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $lot = ($_POST['aksi'] ?? '') === 'pilih' ? rk_lot((int)($_POST['id'] ?? 0)) : null;
    if (!$lot) {
        set_flash(e(t('Lot tidak dijumpai.')), false);
        header('Location: cari-lot.php'); exit;
    }
    if ($lot['lot_status'] !== 'kosong') {   // semakan semula: lot mungkin telah dipohon / disewa
        set_flash(e(t('Lot ini tidak lagi tersedia untuk dipilih. Sila pilih lot lain.')), false);
        header('Location: cari-lot.php?lot=' . (int)$lot['id']); exit;
    }
    $_SESSION['lot_pilihan'] = (int)$lot['id'];
    header('Location: permohonan-baharu.php'); exit;
}

$detail = isset($_GET['lot']) ? rk_lot((int)$_GET['lot']) : null;
$lokasi = rk_lokasi();
$lokasiIds = array_column($lokasi, 'id');
$f = [
    'q'      => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100),
    'lokasi' => in_array((int)($_GET['lokasi'] ?? 0), array_map('intval', $lokasiIds), true) ? (int)$_GET['lokasi'] : 0,
    'status' => isset(LOT_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '',
];
$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));
[$total, $lots] = $detail ? [0, []] : rk_cari_lot($f, $perPage, ($page - 1) * $perPage);
$pilihan = (int)($_SESSION['lot_pilihan'] ?? 0);

require __DIR__ . '/includes/header.php';

/* Butang Pilih Lot (hanya untuk lot Kosong / Tersedia) */
function rk_pilih_btn($lot, $pilihan, $cls = 'btn-sm')
{
    if ($lot['lot_status'] !== 'kosong') return '';
    if ((int)$lot['id'] === $pilihan) {
        return '<a href="permohonan-baharu.php" class="btn btn-mbas ' . $cls . '"><i class="bi bi-check2-circle"></i><span class="' . ($cls === 'btn-sm' ? 'd-none d-sm-inline' : '') . '"> ' . e(t('Lot Dipilih')) . '</span></a>';
    }
    return '<form method="post" action="cari-lot.php" class="d-inline">' . csrf_field()
         . '<input type="hidden" name="aksi" value="pilih"><input type="hidden" name="id" value="' . (int)$lot['id'] . '">'
         . '<button type="submit" class="btn btn-mbas ' . $cls . '" title="' . e(t('Pilih Lot')) . '"><i class="bi bi-hand-index"></i><span class="' . (in_array($cls, ['', 'btn-sm rk-m'], true) ? '' : 'd-none d-sm-inline') . '"> ' . e(t('Pilih Lot')) . '</span></button></form>';
}
?>

<?php if ($detail): /* ================= BUTIRAN LOT ================= */ ?>
    <?php $CRUMB = 'Butiran Lot'; page_header('Butiran Lot', '', '<a href="cari-lot.php" class="btn btn-light-mbas"><i class="bi bi-arrow-left"></i> ' . e(t('Kembali ke Senarai Lot')) . '</a>'); ?>
    <div class="card-mbas pp-accent">
        <div class="card-head">
            <div><h2><i class="bi bi-shop"></i> <?= e($detail['lot_no']) ?></h2><div class="sub"><i class="bi bi-geo-alt"></i> <?= e($detail['location']) ?></div></div>
            <?= rk_badge($detail['lot_status']) ?>
        </div>
        <div class="card-body-mbas">
            <?php $belum = '<span class="text-muted fw-normal">' . e(t('Belum direkodkan oleh MBAS')) . '</span>';
            $info = [
                ['No. Lot', e($detail['lot_no']), 'bi-hash'],
                ['Kod Premis', '<span class="mono">' . e($detail['code']) . '</span>', 'bi-upc'],
                ['Lokasi', e($detail['location']), 'bi-geo-alt'],
                ['Alamat', $detail['address'] ? e($detail['address']) : $belum, 'bi-signpost'],
                ['Keluasan', $detail['size_desc'] ? e($detail['size_desc']) : $belum, 'bi-aspect-ratio'],
                ['Kadar Sewa Bulanan', (float)$detail['monthly_rent'] > 0 ? rm($detail['monthly_rent']) : '<span class="text-muted fw-normal">' . e(t('Ditetapkan oleh MBAS')) . '</span>', 'bi-cash-stack'],
                ['Status', rk_badge($detail['lot_status']), 'bi-flag'],
            ];
            if ($detail['notes']) $info[] = ['Catatan', e($detail['notes']), 'bi-chat-left-text']; ?>
            <div class="row g-3">
                <?php foreach ($info as [$lbl, $val, $ic]): ?>
                <div class="col-sm-6 col-xl-4"><div class="pp-info-box">
                    <div class="cell-sub"><i class="bi <?= $ic ?>"></i> <?= e(t($lbl)) ?></div>
                    <div class="fw-semibold text-break"><?= $val ?></div>
                </div></div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card-body-mbas border-top d-flex flex-wrap gap-2 align-items-center">
            <?php if ($detail['lot_status'] === 'kosong'): ?>
                <?= rk_pilih_btn($detail, $pilihan, '') ?>
                <span class="small text-muted"><?= e(t('Lot yang dipilih akan digunakan dalam borang Permohonan Baharu.')) ?></span>
            <?php else: ?>
                <div class="alert-mbas warn w-100 mb-0"><i class="bi bi-info-circle-fill"></i>
                    <div><?= e(t($detail['lot_status'] === 'proses'
                        ? 'Lot ini sedang dalam proses permohonan dan tidak boleh dipilih buat masa ini.'
                        : 'Lot ini tidak tersedia untuk dipohon.')) ?></div></div>
            <?php endif; ?>
        </div>
    </div>

<?php else: /* ================= SENARAI ================= */ ?>
    <?php page_header('Cari Lot Rumah Kedai', t('Cari lot Rumah Kedai MBAS yang kosong dan pilih lot untuk dipohon.')); ?>

    <?php if (!$lokasi): ?>
        <div class="card-mbas"><div class="empty-state"><i class="bi bi-shop"></i>
            <h2 class="h6 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Maklumat lokasi Rumah Kedai belum tersedia.')) ?></h2>
            <p class="mb-0"><?= e(t('Sila cuba lagi kemudian atau hubungi kaunter MBAS.')) ?></p></div></div>
    <?php else: ?>

    <!-- 1. Lokasi Rumah Kedai -->
    <div class="card-mbas mb-4">
        <div class="card-head"><div><h2><i class="bi bi-geo-alt"></i> <?= e(t('Lokasi Rumah Kedai')) ?></h2><div class="sub"><?= e(t('Klik lokasi untuk melihat lot di lokasi tersebut')) ?></div></div></div>
        <div class="card-body-mbas">
            <div class="row g-3">
                <?php foreach ($lokasi as $l): ?>
                    <div class="col-sm-6 col-xl-4">
                        <a href="cari-lot.php?lokasi=<?= (int)$l['id'] ?>" class="pp-loc<?= $f['lokasi'] === (int)$l['id'] ? ' active' : '' ?>">
                            <span class="pp-loc-ic"><i class="bi bi-shop-window"></i></span>
                            <span class="pp-loc-body"><strong><?= e($l['name']) ?></strong>
                                <span class="pp-loc-meta">
                                    <span class="pp-chip"><i class="bi bi-grid-3x3-gap"></i> <?= $l['total_units'] !== null ? e(t('Jumlah unit')) . ': ' . (int)$l['total_units'] : e(t('Jumlah unit belum disahkan')) ?></span>
                                    <?php if ((int)$l['lot_direkod']): ?>
                                    <span class="pp-chip ok"><i class="bi bi-check-circle"></i> <?= (int)$l['lot_kosong'] ?> <?= e(t('lot tersedia')) ?></span>
                                    <?php else: ?>
                                    <span class="pp-chip muted"><i class="bi bi-hourglass-split"></i> <?= e(t('Maklumat lot belum tersedia')) ?></span>
                                    <?php endif; ?>
                                </span></span>
                            <span class="pp-loc-go"><i class="bi bi-chevron-right"></i></span>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- 2. Carian & penapis + senarai lot -->
    <div class="card-mbas">
        <div class="card-head"><div><h2><i class="bi bi-list-ul"></i> <?= e(t('Senarai Lot')) ?></h2></div>
            <div class="pp-legend"><span><?= e(t('Petunjuk status:')) ?></span><?php foreach (array_keys(LOT_STATUS) as $k) echo rk_badge($k); ?></div></div>
        <form class="filter-bar" method="get" action="cari-lot.php" data-server-filter>
            <div class="search-box"><i class="bi bi-search"></i>
                <input type="search" class="form-control" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="<?= e(t('Cari lokasi atau no. lot...')) ?>" aria-label="<?= e(t('Carian')) ?>"></div>
            <select class="form-select" name="lokasi" aria-label="<?= e(t('Lokasi')) ?>">
                <option value=""><?= e(t('Semua Lokasi')) ?></option>
                <?php foreach ($lokasi as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $f['lokasi'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?>
            </select>
            <select class="form-select" name="status" aria-label="<?= e(t('Status')) ?>">
                <option value=""><?= e(t('Semua Status')) ?></option>
                <?php foreach (LOT_STATUS as $k => $v): ?><option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e(current_lang() === 'en' ? LOT_STATUS_EN[$k] : $v) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-light-mbas"><i class="bi bi-funnel"></i> <?= e(t('Tapis')) ?></button>
            <?php if (array_filter($f)): ?><a href="cari-lot.php" class="btn btn-link btn-sm"><?= e(t('Set semula')) ?></a><?php endif; ?>
        </form>

        <?php if (!$lots): ?>
            <div class="empty-state">
                <i class="bi bi-search"></i>
                <?php if (array_filter($f) && !($f['lokasi'] && !$f['q'] && !$f['status'])): ?>
                    <h2 class="h6 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Tiada lot sepadan dengan carian atau penapis.')) ?></h2>
                <?php else: ?>
                    <h2 class="h6 fw-bold mt-3" style="color:var(--mbas-text)"><?= e(t('Maklumat lot belum diterima daripada MBAS.')) ?></h2>
                    <p class="mb-0"><?= e(t('Senarai lot akan dipaparkan sebaik sahaja maklumat lot dikemas kini oleh MBAS.')) ?></p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-mbas mb-0">
                    <thead><tr><th><?= e(t('No. Lot')) ?></th><th class="d-none d-md-table-cell"><?= e(t('Lokasi')) ?></th><th><?= e(t('Status')) ?></th><th class="text-end d-none d-md-table-cell"><?= e(t('Tindakan')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($lots as $lot): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($lot['lot_no']) ?><div class="cell-sub mono"><?= e($lot['code']) ?></div></td>
                            <td class="d-none d-md-table-cell"><?= e($lot['location']) ?></td>
                            <td><?= rk_badge($lot['lot_status']) ?>
                                <div class="d-md-none mt-2 d-flex gap-1"><a href="cari-lot.php?lot=<?= (int)$lot['id'] ?>" class="btn btn-outline-mbas btn-sm" title="<?= e(t('Lihat Butiran')) ?>"><i class="bi bi-eye"></i><span> <?= e(t('Lihat Butiran')) ?></span></a>
                                <?= rk_pilih_btn($lot, $pilihan, 'btn-sm rk-m') ?></div></td>
                            <td class="text-end text-nowrap d-none d-md-table-cell">
                                <a href="cari-lot.php?lot=<?= (int)$lot['id'] ?>" class="btn btn-outline-mbas btn-sm" title="<?= e(t('Lihat Butiran')) ?>"><i class="bi bi-eye"></i><span class="d-none d-sm-inline"> <?= e(t('Lihat Butiran')) ?></span></a>
                                <?= rk_pilih_btn($lot, $pilihan) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= pager_nav($total, $page, $perPage) ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
