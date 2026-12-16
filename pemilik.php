<?php
$PAGE = 'pemilik'; $TITLE = 'Pengurusan Pemilik';
require_once __DIR__ . '/includes/config.php';

/* ---- Kelulusan pendaftaran akaun portal pemilik ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_access(STAFF, 'pemilik');
    csrf_check();
    $id = preg_replace('/\D/', '', (string)($_POST['id'] ?? ''));   // No. KP pemohon
    $u = strlen($id) === 12 ? user_by_key($id) : null;
    $act = $_POST['action'] ?? '';
    $me = current_user()['uid'];
    if (!$u || $u['role'] !== 'pemilik' || $u['status_code'] !== 'pending_approval') {
        set_flash('Permohonan tidak dijumpai atau telah diproses.', false);
    } elseif ($act === 'approve') {
        $pdo = db();
        $pdo->beginTransaction();
        db_run("UPDATE users SET status = 'active' WHERE id = ?", [$u['uid']]);
        db_run('UPDATE owners SET approved_by = ?, approved_at = NOW(), rejection_reason = NULL WHERE user_id = ?', [$me, $u['uid']]);
        db_run("INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, 'account_approved', ?, ?, 'portal.php')",
               [$u['uid'], 'Akaun portal diluluskan', 'Akaun portal anda telah diluluskan. Anda kini boleh log masuk menggunakan e-mel dan kata laluan.']);
        $pdo->commit();
        audit_log('owner.approve', 'users', $u['uid'], ['status' => 'pending_approval'], ['status' => 'active']);
        set_flash('Akaun portal <strong>' . e($u['name']) . '</strong> telah diluluskan. Pemilik kini boleh log masuk menggunakan e-mel.');
    } elseif ($act === 'reject') {
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($reason === '') {
            set_flash('Sila nyatakan sebab penolakan.', false);
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            db_run("UPDATE users SET status = 'rejected' WHERE id = ?", [$u['uid']]);
            db_run('UPDATE owners SET approved_by = ?, approved_at = NULL, rejection_reason = ? WHERE user_id = ?', [$me, mb_substr($reason, 0, 255), $u['uid']]);
            $pdo->commit();
            audit_log('owner.reject', 'users', $u['uid'], ['status' => 'pending_approval'], ['status' => 'rejected', 'reason' => $reason]);
            set_flash('Permohonan <strong>' . e($u['name']) . '</strong> telah ditolak.');
        }
    }
    header('Location: pemilik.php#permohonan'); exit;
}

require __DIR__ . '/includes/header.php';
$pending = array_filter(users_load(), fn($u) => $u['role'] === 'pemilik' && $u['status'] === 'Menunggu');

$rows = [
    ['Mohd Ahmad bin Ismail', '780512-02-5531', '012-456 7890', 'Kedai Runcit Pak Mat', 1, 'Aktif'],
    ['Salmah binti Yusof', '820304-02-6642', '019-334 2211', 'Restoran Nasi Kandar Salmah', 2, 'Aktif'],
    ['Nur Aisyah binti Hamid', '900921-02-5120', '017-552 8812', 'Butik Aisyah Collection', 1, 'Aktif'],
    ['Ali bin Osman', '750118-02-5013', '013-998 1123', 'Kedai Gunting Rambut Ali', 1, 'Tunggakan'],
    ['Rohani binti Said', '680707-02-5340', '011-2345 6677', 'Warung Kopi Mak Long', 1, 'Tunggakan'],
    ['Lim Chee Keong', '850630-02-5777', '012-778 9900', 'Kedai Elektrik Lim', 3, 'Aktif'],
];
?>

<?php page_header('Pengurusan Pemilik', 'Maklumat penyewa dan pemilik perniagaan premis MBAS.',
    '<button class="btn btn-outline-mbas"><i class="bi bi-file-earmark-excel"></i> Eksport</button>'
  . '<button class="btn btn-mbas"><i class="bi bi-person-plus"></i> Daftar Pemilik</button>'); ?>

<div class="card-mbas mb-4" id="permohonan">
    <div class="card-head">
        <div><h2>Permohonan Akaun Portal <?php if ($pending): ?><span class="nav-pill ms-1" style="vertical-align:2px"><?= count($pending) ?></span><?php endif; ?></h2>
            <div class="sub">Pemilik yang mendaftar sendiri — semak No. KP &amp; no. akaun sewaan dengan rekod MBAS sebelum meluluskan</div></div>
    </div>
    <?php if (!$pending): ?>
        <div class="empty-state py-4" style="border-top:1px solid var(--mbas-border)"><i class="bi bi-inbox"></i><p class="mb-0 mt-2">Tiada permohonan menunggu pengesahan.</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Pemohon</th><th>No. KP / No. Akaun</th><th>Perniagaan</th><th>Tarikh Daftar</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($pending as $pid => $p):
                $w = array_values(array_filter(explode(' ', $p['name']), fn($x) => !in_array(strtolower($x), ['bin', 'binti'])));
                $pi = strtoupper(substr($w[0] ?? '', 0, 1) . substr($w[1] ?? '', 0, 1)); ?>
                <tr>
                    <td><div class="d-flex align-items-center gap-3"><span class="mini-avatar" style="background:#FEF7E0;color:#8A6A00"><?= e($pi) ?></span>
                        <div><div class="cell-main"><?= e($p['name']) ?></div><div class="cell-sub"><?= e($p['phone'] ?? '') ?> · <?= e($p['email']) ?></div></div></div></td>
                    <td><div class="mono small"><?= e($p['ic']) ?></div><div class="mono small text-mbas"><?= e($p['akaun']) ?></div></td>
                    <td><?= e($p['unit']) ?></td>
                    <td class="small text-muted"><?= date('d/m/Y H:i', strtotime($p['created'])) ?></td>
                    <td>
                        <div class="row-actions">
                            <form method="post" class="d-inline" onsubmit="return confirm('Luluskan akaun portal untuk <?= e($p['name']) ?>?')">
                                <?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= e($pid) ?>">
                                <button class="btn btn-mbas btn-sm"><i class="bi bi-check-lg"></i> Lulus</button>
                            </form>
                            <button class="btn btn-outline-mbas btn-sm" style="color:var(--mbas-red)" data-reject data-id="<?= e($pid) ?>" data-name="<?= e($p['name']) ?>"><i class="bi bi-x-lg"></i> Tolak</button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="modalTolak" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" id="tolakId">
            <div class="modal-header"><div><h5 class="modal-title fw-bold">Tolak Permohonan</h5><div class="small text-muted" id="tolakName"></div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body px-4">
                <label class="form-label" for="reason">Sebab Penolakan</label>
                <textarea class="form-control" id="reason" name="reason" rows="3" required maxlength="300" placeholder="cth: No. akaun sewaan tidak sepadan dengan No. KP dalam rekod MBAS."></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-danger"><i class="bi bi-x-lg"></i> Tolak Permohonan</button></div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-reject]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('tolakId').value = b.dataset.id;
            document.getElementById('tolakName').textContent = b.dataset.name;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTolak')).show();
        });
    });
});
</script>

<div class="card-mbas">
    <?= filter_bar('Cari nama, No. KP atau syarikat...', ['Semua Status' => ['Aktif', 'Tunggakan', 'Tidak Aktif']]) ?>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Pemilik</th><th>No. Kad Pengenalan</th><th>No. Telefon</th><th>Nama Perniagaan</th><th class="text-center">Premis</th><th>Status</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as [$nama, $ic, $tel, $biz, $n, $st]):
                $ini = implode('', array_map(fn($w) => $w[0], array_slice(explode(' ', $nama), 0, 2))); ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <span class="mini-avatar"><?= e(strtoupper($ini)) ?></span>
                            <div class="cell-main"><?= e($nama) ?></div>
                        </div>
                    </td>
                    <td class="mono"><?= $ic ?></td>
                    <td><?= $tel ?></td>
                    <td><?= e($biz) ?></td>
                    <td class="text-center"><span class="chip"><?= $n ?></span></td>
                    <td><?= status_badge($st) ?></td>
                    <td><?= row_actions() ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= pager(count($rows), '982') ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
