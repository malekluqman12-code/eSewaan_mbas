<?php
/**
 * Carian global (kotak carian di topbar) — staf sahaja, BACA SAHAJA.
 * Hasil dipaparkan hanya bagi modul yang dibenarkan kepada pengguna (Super Admin: semua).
 */
$PAGE = 'carian'; $TITLE = 'Carian'; $CRUMB = 'Carian';
require __DIR__ . '/includes/header.php';   // kawalan akses: superadmin & admin

const CARIAN_HAD = 10;
const CARIAN_PREMIS_STATUS = ['vacant' => 'Kosong', 'rented' => 'Disewa', 'maintenance' => 'Penyelenggaraan', 'inactive' => 'Tidak Aktif'];
const CARIAN_SEWAAN_STATUS = ['active' => 'Aktif', 'pending' => 'Menunggu', 'expired' => 'Tamat', 'terminated' => 'Ditamatkan'];

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) > 100) $q = mb_substr($q, 0, 100);
$like = '%' . addcslashes($q, '%_\\') . '%';
$digits = preg_match('/^[0-9\s-]+$/', $q) ? preg_replace('/\D/', '', $q) : '';
$ok = mb_strlen($q) >= 2;

$sec = [];   // modul => [tajuk, ikon, pautan "lihat semua", baris]
if ($ok && can('premis')) {
    $rows = db_run("SELECT p.code, p.lot_no, p.status, l.name AS location FROM premises p JOIN locations l ON l.id = p.location_id
                     WHERE p.code LIKE ? OR p.lot_no LIKE ? OR l.name LIKE ?
                     ORDER BY p.code LIMIT " . CARIAN_HAD, [$like, $like, $like])->fetchAll();
    $sec['premis'] = ['Premis', 'bi-shop', 'premis.php?q=' . urlencode($q), array_map(fn($r) => [
        $r['code'], $r['lot_no'] . ', ' . $r['location'], CARIAN_PREMIS_STATUS[$r['status']] ?? $r['status'], 'premis.php?q=' . urlencode($r['code'])], $rows)];
}
if ($ok && can('pemilik')) {
    $rows = db_run("SELECT o.full_name, o.ic_no, o.phone FROM owners o LEFT JOIN users u ON u.id = o.user_id
                     WHERE (o.full_name LIKE ? OR o.phone LIKE ? OR u.email LIKE ?" . ($digits !== '' ? ' OR o.ic_no LIKE ?' : '') . ")
                       AND NOT (u.status IS NOT NULL AND u.status IN ('pending_otp', 'pending_approval', 'rejected')
                                AND NOT EXISTS (SELECT 1 FROM rentals r WHERE r.owner_id = o.id))
                     ORDER BY o.full_name LIMIT " . CARIAN_HAD,
                   array_merge([$like, $like, $like], $digits !== '' ? ['%' . $digits . '%'] : []))->fetchAll();
    $sec['pemilik'] = ['Pemilik', 'bi-people', 'pemilik.php?q=' . urlencode($q), array_map(function ($r) {
        $ic = preg_replace('/^(\d{6})(\d{2})(\d{4})$/', '$1-$2-$3', $r['ic_no']);
        return [$r['full_name'], $ic . ($r['phone'] ? ' · ' . $r['phone'] : ''), null, 'pemilik.php?q=' . urlencode($r['ic_no'])];
    }, $rows)];
}
if ($ok && can('sewaan')) {
    $rows = db_run("SELECT r.agreement_no, r.account_no, r.business_name, r.status, o.full_name, p.lot_no, l.name AS location
                      FROM rentals r JOIN owners o ON o.id = r.owner_id JOIN premises p ON p.id = r.premise_id JOIN locations l ON l.id = p.location_id
                     WHERE r.agreement_no LIKE ? OR r.account_no LIKE ? OR r.business_name LIKE ? OR o.full_name LIKE ?
                     ORDER BY r.start_date DESC LIMIT " . CARIAN_HAD, [$like, $like, $like, $like])->fetchAll();
    $sec['sewaan'] = ['Sewaan', 'bi-file-earmark-text', 'sewaan.php?q=' . urlencode($q), array_map(fn($r) => [
        $r['agreement_no'] . ' · ' . $r['account_no'], $r['business_name'] . ' · ' . $r['full_name'] . ' · ' . $r['lot_no'] . ', ' . $r['location'],
        CARIAN_SEWAAN_STATUS[$r['status']] ?? $r['status'], 'sewaan.php?q=' . urlencode($r['agreement_no'])], $rows)];
}
$total = array_sum(array_map(fn($s) => count($s[3]), $sec));
$searchable = can_any(['premis', 'pemilik', 'sewaan']);
?>

<?php page_header('Carian', $ok ? 'Hasil carian bagi "' . $q . '"' : 'Cari premis, pemilik atau no. akaun.'); ?>

<div class="card-mbas mb-4">
    <form class="filter-bar" method="get" action="carian.php" role="search">
        <div class="search-box"><i class="bi bi-search"></i><input type="search" class="form-control" name="q" maxlength="100" value="<?= e($q) ?>" placeholder="Cari premis, pemilik atau no. akaun..." autofocus></div>
        <button class="btn btn-mbas" type="submit"><i class="bi bi-search"></i> Cari</button>
    </form>
</div>

<?php if (!$searchable): ?>
    <div class="alert-mbas warn"><i class="bi bi-shield-lock"></i><div>Anda tidak mempunyai capaian kepada modul yang boleh dicari (Premis, Pemilik atau Sewaan).</div></div>
<?php elseif ($q !== '' && !$ok): ?>
    <div class="alert-mbas warn"><i class="bi bi-info-circle"></i><div>Sila masukkan sekurang-kurangnya 2 aksara.</div></div>
<?php elseif ($ok && !$total): ?>
    <div class="card-mbas"><div class="empty-state"><i class="bi bi-search"></i><p class="mb-0 mt-3">Tiada rekod sepadan dengan carian anda.</p></div></div>
<?php elseif ($ok): ?>
    <?php foreach ($sec as [$title, $icon, $all, $rows]): if (!$rows) continue; ?>
    <div class="card-mbas mb-4">
        <div class="card-head">
            <div><h2><i class="bi <?= $icon ?> me-2"></i><?= e($title) ?></h2><div class="sub"><?= count($rows) ?> rekod<?= count($rows) >= CARIAN_HAD ? ' (dipaparkan maksimum ' . CARIAN_HAD . ')' : '' ?></div></div>
            <a href="<?= e($all) ?>" class="btn btn-light-mbas btn-sm">Lihat Semua <i class="bi bi-arrow-right"></i></a>
        </div>
        <?php foreach ($rows as [$main, $sub, $status, $href]): ?>
            <a href="<?= e($href) ?>" class="list-row text-decoration-none" style="color:inherit">
                <div class="grow"><div class="title"><?= e($main) ?></div><div class="meta"><?= e($sub) ?></div></div>
                <?= $status ? status_badge($status) : '' ?>
                <i class="bi bi-chevron-right text-muted ms-2"></i>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
