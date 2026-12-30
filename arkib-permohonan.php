<?php
/**
 * Arkib Permohonan — Admin MBAS.
 *  - Senarai permohonan Ditolak / Tidak Lulus yang telah diarkibkan (applications.is_archived = 1).
 *  - Cari, lihat butiran (permohonan.php?id=N) & dokumen (kawalan akses dokumen-permohonan.php).
 *  - Pulihkan: POST ke permohonan.php (aksi=pulihkan, CSRF). Status asal dikekalkan.
 *  - Tiada rekod dipadam. Migrasi: database/migrasi_arkib.sql
 */
$PAGE = 'arkib-permohonan'; $TITLE = 'Permohonan Disimpan'; $ALLOW = ['admin'];
require_once __DIR__ . '/includes/config.php';
require_access($ALLOW, 'sewaan');
require_once __DIR__ . '/includes/permohonan.php';

$siap = permohonan_arkib_ready();
$f = ['q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100)];
$perPage = 15;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = 0; $apps = [];
if ($siap) {
    $from = 'FROM applications a JOIN users u ON u.id = a.user_id LEFT JOIN owners o ON o.user_id = a.user_id
             LEFT JOIN premises p ON p.id = a.premise_id LEFT JOIN locations l ON l.id = p.location_id
             LEFT JOIN users ab ON ab.id = a.archived_by';
    $w = ['a.is_archived = 1']; $args = [];
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $w[] = '(a.ref_no LIKE ? OR o.full_name LIKE ? OR u.name LIKE ? OR o.ic_no LIKE ? OR a.business_name LIKE ? OR p.lot_no LIKE ? OR l.name LIKE ?)';
        array_push($args, $like, $like, $like, $like, $like, $like, $like);
    }
    $where = implode(' AND ', $w);
    $total = (int)db_value("SELECT COUNT(*) $from WHERE $where", $args);
    $page = min($page, max(1, (int)ceil($total / $perPage)));
    $apps = db_run("SELECT a.id, a.ref_no, a.status, a.business_name, a.created_at, a.archived_at,
                           COALESCE(o.full_name, u.name) AS pemohon, p.code AS premise_code, p.lot_no, l.name AS location, ab.name AS archived_by_name
                    $from WHERE $where
                    ORDER BY a.archived_at DESC, a.id DESC
                    LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $args)->fetchAll();
}

require __DIR__ . '/includes/header.php';
page_header('Permohonan Disimpan', t('Permohonan Ditolak dan Tidak Lulus yang telah disimpan. Rekod dan dokumen dikekalkan.'),
    '<a href="permohonan.php" class="btn btn-light-mbas btn-sm"><i class="bi bi-arrow-left"></i> ' . e(t('Semakan Permohonan')) . '</a>');

if (!$siap): ?>
<div class="alert-mbas warn mb-4"><i class="bi bi-exclamation-triangle-fill"></i><div><?= e(t('Fungsi Permohonan Disimpan belum tersedia dalam pangkalan data ini (migrasi belum dijalankan).')) ?></div></div>
<?php require __DIR__ . '/includes/footer.php'; return; endif; ?>

<div class="card-mbas">
    <div class="card-head"><div><h2><i class="bi bi-archive"></i> <?= e(t('Senarai Permohonan Disimpan')) ?></h2><div class="sub"><?= e(sprintf(t('%d permohonan'), $total)) ?> · <?= e(t('Ditolak dan Tidak Lulus')) ?></div></div></div>
    <form class="filter-bar" method="get" action="arkib-permohonan.php" data-server-filter>
        <div class="search-box"><i class="bi bi-search"></i>
            <input type="search" class="form-control" name="q" maxlength="100" value="<?= e($f['q']) ?>" placeholder="<?= e(t('Cari no. rujukan, pemohon, No. KP, perniagaan, lot atau lokasi...')) ?>" aria-label="<?= e(t('Carian')) ?>"></div>
        <button type="submit" class="btn btn-light-mbas"><i class="bi bi-search"></i> <?= e(t('Cari')) ?></button>
        <?php if ($f['q'] !== ''): ?><a href="arkib-permohonan.php" class="btn btn-link btn-sm"><?= e(t('Set semula')) ?></a><?php endif; ?>
    </form>
    <?php if (!$apps): ?>
        <div class="empty-state">
            <i class="bi bi-archive"></i>
            <p class="mb-0"><?= e(t($f['q'] !== '' ? 'Tiada permohonan yang sepadan dengan carian anda.' : 'Tiada Permohonan Disimpan.')) ?></p>
        </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas mb-0">
            <thead><tr>
                <th><?= e(t('No. Rujukan')) ?></th><th><?= e(t('Nama Pemohon')) ?></th><th><?= e(t('Lokasi Rumah Kedai')) ?></th>
                <th><?= e(t('Status')) ?></th><th><?= e(t('Tarikh Disimpan')) ?></th>
                <th class="text-end"><?= e(t('Tindakan')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($apps as $a): ?>
                <tr>
                    <td><span class="mono fw-semibold"><?= e($a['ref_no']) ?></span>
                        <div class="cell-sub text-nowrap" title="<?= e(t('Tarikh Permohonan')) ?>"><i class="bi bi-calendar3"></i> <?= date('d/m/Y', strtotime($a['created_at'])) ?></div></td>
                    <td><span class="fw-semibold" data-no-i18n><?= e($a['pemohon']) ?></span>
                        <div class="cell-sub" data-no-i18n><?= e($a['business_name'] ?: '—') ?></div></td>
                    <td><?= $a['location'] !== null ? e($a['location']) . '<div class="cell-sub">' . e($a['lot_no']) . ' · ' . e($a['premise_code']) . '</div>' : '—' ?></td>
                    <td><?= permohonan_badge($a['status']) ?></td>
                    <td class="text-nowrap"><?= date('d/m/Y, h:i A', strtotime($a['archived_at'])) ?>
                        <div class="cell-sub" data-no-i18n><?= e($a['archived_by_name'] ?? '—') ?></div></td>
                    <td class="text-end text-nowrap">
                        <a href="permohonan.php?id=<?= (int)$a['id'] ?>" class="btn btn-outline-mbas btn-sm"><i class="bi bi-eye"></i> <?= e(t('Lihat Butiran')) ?></a>
                        <button type="button" class="btn btn-light-mbas btn-sm" data-pulih="<?= (int)$a['id'] ?>" data-ref="<?= e($a['ref_no']) ?>" title="<?= e(t('Kembalikan')) ?>" aria-label="<?= e(t('Kembalikan')) ?>"><i class="bi bi-arrow-counterclockwise"></i><span class="pa-lg-text"> <?= e(t('Kembalikan')) ?></span></button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager_nav($total, $page, $perPage) ?>
    <?php endif; ?>
</div>

<!-- Modal pengesahan pulihkan -->
<div class="modal fade" id="modalPulih" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="permohonan.php">
            <?= csrf_field() ?>
            <input type="hidden" name="id" id="p_id" value="">
            <input type="hidden" name="aksi" value="pulihkan">
            <input type="hidden" name="dari" value="arkib">
            <div class="modal-header">
                <h5 class="modal-title"><?= e(t('Kembalikan Permohonan')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2"><?= e(t('No. Permohonan')) ?> <b class="mono" id="p_ref" data-no-i18n></b></p>
                <p class="mb-0 text-muted"><?= e(t('Permohonan akan dikembalikan ke senarai Semakan Permohonan. Status asal permohonan dikekalkan.')) ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal"><?= e(t('Batal')) ?></button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-arrow-counterclockwise"></i> <?= e(t('Sahkan Kembalikan')) ?></button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('modalPulih'), modal = new bootstrap.Modal(el);
    document.querySelectorAll('[data-pulih]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('p_id').value = btn.getAttribute('data-pulih');
            document.getElementById('p_ref').textContent = btn.getAttribute('data-ref');
            modal.show();
        });
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php';
