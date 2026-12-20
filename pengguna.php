<?php
$PAGE = 'pengguna'; $TITLE = 'Pengurusan Admin'; $ALLOW = ['superadmin'];
require_once __DIR__ . '/includes/config.php';

/* ==========================================================================
   TINDAKAN (POST) — hanya Super Admin
   ========================================================================== */
function clean_perms($in)
{
    global $MODULES;
    return array_values(array_intersect(array_keys($MODULES), (array)$in));
}
function invite_url($token)
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/jemputan.php?token=' . $token;
}
/** Jana jemputan baharu (pautan lama dibatalkan). Pulangkan token asal untuk pautan. */
function new_invite($uid, $by)
{
    $token = bin2hex(random_bytes(24));
    db_run('UPDATE user_invitations SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$uid]);
    db_run('INSERT INTO user_invitations (user_id, token_hash, expires_at, created_by) VALUES (?, ?, NOW() + INTERVAL ? DAY, ?)',
           [$uid, hash('sha256', $token), INVITE_DAYS, $by]);   // simpan hash sahaja
    return $token;
}
function invite_box($name, $token)
{
    $url = e(invite_url($token));
    return 'Jemputan untuk <strong>' . e($name) . '</strong> telah dijana. Salin pautan di bawah dan hantar kepada admin tersebut (sah selama ' . INVITE_DAYS . ' hari):'
         . '<div class="invite-link"><input class="form-control form-control-sm" value="' . $url . '" readonly onclick="this.select()">'
         . '<button type="button" class="btn btn-mbas btn-sm" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);this.innerHTML=\'<i class=&quot;bi bi-check2&quot;></i> Disalin\'"><i class="bi bi-clipboard"></i> Salin</button></div>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_access(['superadmin']);
    csrf_check();
    $me = current_user()['uid'];
    require_once __DIR__ . '/includes/notif.php';
    $meName = current_user()['name'];
    $act = $_POST['action'] ?? '';
    $id = normalize_login($_POST['id'] ?? '');
    $target = $id !== '' ? user_by_key($id) : null;
    $errors = [];

    if ($act === 'invite') {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $unit  = trim($_POST['unit'] ?? '');
        $uid   = strtolower(trim($_POST['username'] ?? ''));
        $perms = clean_perms($_POST['perms'] ?? []);

        if ($name === '') $errors[] = 'Nama penuh diperlukan.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Alamat e-mel tidak sah.';
        if (!preg_match('/^[a-z][a-z0-9._]{2,29}$/', $uid)) $errors[] = 'ID pengguna mesti 3–30 aksara, bermula dengan huruf (a-z, 0-9, titik, garis bawah).';
        elseif (db_value('SELECT 1 FROM users WHERE username = ?', [$uid])) $errors[] = 'ID pengguna "' . $uid . '" telah digunakan.';
        if ($email !== '' && db_value('SELECT 1 FROM users WHERE email = ?', [$email])) $errors[] = 'E-mel ini telah didaftarkan.';
        if (!$perms) $errors[] = 'Pilih sekurang-kurangnya satu modul untuk admin ini.';

        if ($errors) {
            $_SESSION['invite_old'] = $_POST;
            set_flash(implode('<br>', array_map('e', $errors)), false);
            header('Location: pengguna.php#jemput'); exit;
        }
        $pdo = db();
        $pdo->beginTransaction();
        db_run("INSERT INTO users (role_id, name, email, username, position, status, created_by) VALUES (?, ?, ?, ?, ?, 'invited', ?)",
               [role_id('admin'), $name, $email, $uid, $unit !== '' ? $unit : null, $me]);
        $newId = (int)$pdo->lastInsertId();
        user_set_perms($newId, $perms, $me);
        $token = new_invite($newId, $me);
        $pdo->commit();
        audit_log('admin.invite', 'users', $newId, null, ['username' => $uid, 'email' => $email, 'perms' => $perms]);
        notif_admin_activity('admin_invite', 'Admin baharu dijemput', $meName . ' menjemput ' . $name . ' (' . $uid . ') sebagai Admin MBAS.', $me);
        set_flash(invite_box($name, $token));
    }
    elseif (!$target || $target['role'] !== 'admin') {
        set_flash('Akaun admin tidak dijumpai.', false);
    }
    elseif ($act === 'perms') {
        $perms = clean_perms($_POST['perms'] ?? []);
        user_set_perms($target['uid'], $perms, $me);
        audit_log('admin.permissions', 'users', $target['uid'], ['perms' => $target['perms']], ['perms' => $perms]);
        notif_admin_activity('admin_permissions', 'Kebenaran Admin dikemaskini', 'Kebenaran ' . $target['name'] . ' (' . $target['id'] . ') dikemaskini kepada ' . count($perms) . ' modul oleh ' . $meName . '.', $me);
        notif_admin_perms_changed($target['uid'], count($perms));
        set_flash('Kebenaran <strong>' . e($target['name']) . '</strong> dikemaskini: ' . count($perms) . ' modul. Perubahan berkuat kuasa serta-merta.');
    }
    elseif ($act === 'toggle' && $target['status'] !== 'Dijemput') {
        $new = $target['status_code'] === 'active' ? 'inactive' : 'active';
        db_run('UPDATE users SET status = ? WHERE id = ?', [$new, $target['uid']]);
        audit_log('admin.status', 'users', $target['uid'], ['status' => $target['status_code']], ['status' => $new]);
        notif_admin_activity('admin_status', 'Status akaun Admin dikemaskini', 'Akaun ' . $target['name'] . ' (' . $target['id'] . ') kini ' . STATUS_BM[$new] . '.', $me);
        set_flash('Akaun <strong>' . e($target['name']) . '</strong> kini ' . strtolower(STATUS_BM[$new]) . '.');
    }
    elseif ($act === 'reinvite' && $target['status'] === 'Dijemput') {
        $token = new_invite($target['uid'], $me);
        audit_log('admin.reinvite', 'users', $target['uid']);
        set_flash(invite_box($target['name'], $token));
    }
    elseif ($act === 'revoke' && $target['status'] === 'Dijemput') {
        // Kebenaran & jemputan dipadam bersama (ON DELETE CASCADE)
        db_run("DELETE FROM users WHERE id = ? AND status = 'invited'", [$target['uid']]);
        audit_log('admin.revoke', 'users', $target['uid'], ['username' => $target['id'], 'email' => $target['email']]);
        notif_admin_activity('admin_revoke', 'Jemputan Admin dibatalkan', 'Jemputan untuk ' . $target['name'] . ' (' . $target['id'] . ') telah dibatalkan oleh ' . $meName . '.', $me);
        set_flash('Jemputan untuk <strong>' . e($target['name']) . '</strong> telah dibatalkan.');
    }
    header('Location: pengguna.php'); exit;
}

/* ==========================================================================
   PAPARAN
   ========================================================================== */
require __DIR__ . '/includes/header.php';

$users = users_load();
$staff = array_filter($users, fn($u) => in_array($u['role'], STAFF, true));
uasort($staff, fn($a, $b) => [$a['role'] !== 'superadmin', $a['status'] === 'Dijemput', $a['name']] <=> [$b['role'] !== 'superadmin', $b['status'] === 'Dijemput', $b['name']]);
$admins = array_filter($staff, fn($u) => $u['role'] === 'admin');
$nAktif = count(array_filter($admins, fn($u) => $u['status'] === 'Aktif'));
$nJemput = count(array_filter($admins, fn($u) => $u['status'] === 'Dijemput'));
$old = $_SESSION['invite_old'] ?? []; unset($_SESSION['invite_old']);

$groups = [];
foreach ($MODULES as $k => $m) $groups[$m[3]][$k] = $m;

function fmt_dt($iso) { return $iso ? date('d/m/Y H:i', strtotime($iso)) : '—'; }

/** Senarai semak kebenaran (dikongsi borang jemput & kemaskini) */
function perm_picker($prefix, array $checked)
{
    global $groups;
    $h = '<div class="d-flex gap-2 flex-wrap mb-1">'
       . '<span class="small fw-semibold text-muted me-1 align-self-center">Templat:</span>'
       . '<button type="button" class="chip" data-preset="pembayaran,pengesahan,sejarah,tunggakan">Kewangan</button>'
       . '<button type="button" class="chip" data-preset="premis,lokasi,pemilik,sewaan">Premis &amp; Sewaan</button>'
       . '<button type="button" class="chip" data-preset="laporan,sejarah">Laporan sahaja</button>'
       . '<button type="button" class="chip" data-preset="*">Semua modul</button>'
       . '<button type="button" class="chip" data-preset="">Kosongkan</button></div>';
    foreach ($groups as $g => $mods) {
        $h .= '<div class="perm-group"><span>' . e($g) . '</span><button type="button" data-group-toggle>Pilih semua</button></div><div class="perm-grid">';
        foreach ($mods as $k => [$label, $icon, , , $desc]) {
            $h .= '<label class="perm-item"><input type="checkbox" class="form-check-input" name="perms[]" value="' . $k . '" id="' . $prefix . '-' . $k . '"' . (in_array($k, $checked, true) ? ' checked' : '') . '>'
                . '<i class="bi ' . $icon . '"></i><span><strong>' . e($label) . '</strong><small>' . e($desc) . '</small></span></label>';
        }
        $h .= '</div>';
    }
    return $h;
}
?>

<?php page_header('Pengurusan Admin', 'Jemput admin baharu dan tetapkan modul yang boleh dicapai oleh setiap admin.',
    '<button class="btn btn-mbas" data-bs-toggle="modal" data-bs-target="#modalJemput"><i class="bi bi-person-plus"></i> Jemput Admin</button>'); ?>

<div class="stat-grid">
    <?= stat_card('Super Admin', count($staff) - count($admins), 'bi-shield-lock', 'Capaian penuh & urus admin') ?>
    <?= stat_card('Admin Aktif', $nAktif, 'bi-person-check', 'Capaian ikut kebenaran') ?>
    <?= stat_card('Jemputan Belum Diterima', $nJemput, 'bi-envelope-paper', 'Pautan sah ' . INVITE_DAYS . ' hari', 'yellow') ?>
</div>

<div class="card-mbas">
    <div class="card-head"><div><h2>Senarai Pentadbir</h2><div class="sub">Klik "Kebenaran" untuk menukar modul yang boleh dilihat oleh admin</div></div></div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Pentadbir</th><th>Jawatan / Jabatan</th><th>Modul Dibenarkan</th><th>Status</th><th>Log Masuk Terakhir</th><th class="text-end">Tindakan</th></tr></thead>
            <tbody>
            <?php foreach ($staff as $id => $u):
                $w = array_values(array_filter(explode(' ', $u['name']), fn($x) => !in_array(strtolower($x), ['bin', 'binti'])));
                $ini = strtoupper(substr($w[0] ?? '', 0, 1) . substr($w[1] ?? '', 0, 1));
                $isSA = $u['role'] === 'superadmin'; ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <span class="mini-avatar" <?= $isSA ? 'style="background:var(--mbas-dark);color:#fff"' : '' ?>><?= e($ini) ?></span>
                            <div>
                                <div class="cell-main"><?= e($u['name']) ?> <?= $id === $USER['id'] ? '<span class="cell-sub">(anda)</span>' : '' ?></div>
                                <div class="cell-sub">@<?= e($id) ?> · <?= e($u['email']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td><span class="role-tag role-tag-<?= $u['role'] ?>"><?= e($ROLES[$u['role']]) ?></span><div class="cell-sub mt-1"><?= e($u['unit'] ?: '—') ?></div></td>
                    <td>
                        <div class="perm-chips">
                        <?php if ($isSA): ?>
                            <span class="perm-chip all"><i class="bi bi-infinity"></i> Semua modul + Pentadbiran</span>
                        <?php elseif (!$u['perms']): ?>
                            <span class="perm-chip" style="background:#FDECEE;color:var(--mbas-red)">Tiada modul</span>
                        <?php else: foreach ($u['perms'] as $p): ?>
                            <span class="perm-chip"><i class="bi <?= $MODULES[$p][1] ?>"></i><?= e($MODULES[$p][0]) ?></span>
                        <?php endforeach; endif; ?>
                        </div>
                    </td>
                    <td>
                        <?= status_badge($u['status']) ?>
                        <?php if ($u['status'] === 'Dijemput' && !empty($u['invite_expires'])):
                            $exp = $u['invite_expires'] < db_value('SELECT NOW()'); ?>
                            <div class="cell-sub mt-1 <?= $exp ? 'text-danger' : '' ?>"><?= $exp ? 'Pautan tamat tempoh' : 'Tamat ' . date('d/m/Y', strtotime($u['invite_expires'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= fmt_dt($u['last_login']) ?></td>
                    <td>
                        <?php if (!$isSA): ?>
                        <div class="row-actions">
                            <button class="btn btn-light-mbas btn-sm" data-edit-perms
                                    data-id="<?= e($id) ?>" data-name="<?= e($u['name']) ?>" data-perms="<?= e(json_encode($u['perms'])) ?>">
                                <i class="bi bi-sliders"></i> Kebenaran</button>
                            <?php if ($u['status'] === 'Dijemput'): ?>
                                <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="reinvite"><input type="hidden" name="id" value="<?= e($id) ?>">
                                    <button class="btn-icon" title="Jana semula pautan jemputan"><i class="bi bi-link-45deg"></i></button></form>
                                <form method="post" class="d-inline" onsubmit="return confirm('Batalkan jemputan untuk <?= e($u['name']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= e($id) ?>">
                                    <button class="btn-icon danger" title="Batalkan jemputan"><i class="bi bi-x-lg"></i></button></form>
                            <?php else: $on = $u['status'] === 'Aktif'; ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('<?= $on ? 'Nyahaktifkan' : 'Aktifkan semula' ?> akaun <?= e($u['name']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= e($id) ?>">
                                    <button class="btn-icon <?= $on ? 'danger' : '' ?>" title="<?= $on ? 'Nyahaktifkan' : 'Aktifkan semula' ?>"><i class="bi <?= $on ? 'bi-slash-circle' : 'bi-arrow-counterclockwise' ?>"></i></button></form>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                            <div class="text-end small text-muted">—</div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$Y = '<i class="bi bi-check-circle-fill text-success"></i>';
$N = '<i class="bi bi-dash-circle" style="color:#B8CCE0"></i>';
$activeAdmins = array_filter($admins, fn($u) => $u['status'] !== 'Tidak Aktif');
?>
<div class="card-mbas">
    <div class="card-head"><div><h2>Matriks Kebenaran</h2><div class="sub">Modul yang boleh dicapai oleh setiap pentadbir</div></div></div>
    <div class="table-responsive">
        <table class="table table-mbas">
            <thead><tr><th>Modul</th><th class="text-center">Super Admin</th>
                <?php foreach ($activeAdmins as $id => $u): ?><th class="text-center" title="<?= e($u['name']) ?>">@<?= e($id) ?></th><?php endforeach; ?>
                <th class="text-center">Pemilik Premis</th></tr></thead>
            <tbody>
            <tr><td class="cell-main">Dashboard</td><td class="text-center"><?= $Y ?></td><?php foreach ($activeAdmins as $u) echo '<td class="text-center">' . $Y . '</td>'; ?><td class="text-center"><span class="small fw-semibold text-mbas">Portal sendiri</span></td></tr>
            <?php foreach ($MODULES as $k => [$label]): ?>
                <tr><td class="cell-main"><?= e($label) ?></td><td class="text-center"><?= $Y ?></td>
                    <?php foreach ($activeAdmins as $u) echo '<td class="text-center">' . (in_array($k, $u['perms'], true) ? $Y : $N) . '</td>'; ?>
                    <td class="text-center"><?= in_array($k, ['pembayaran', 'sejarah', 'tunggakan']) ? '<span class="small fw-semibold text-mbas">Sendiri sahaja</span>' : $N ?></td></tr>
            <?php endforeach; ?>
            <?php foreach (['Pengurusan Admin', 'Tetapan Sistem'] as $l): ?>
                <tr style="background:#FAFCFE"><td class="cell-main"><?= $l ?></td><td class="text-center"><?= $Y ?></td><?php foreach ($activeAdmins as $u) echo '<td class="text-center">' . $N . '</td>'; ?><td class="text-center"><?= $N ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ===== Modal: Jemput Admin ===== -->
<div class="modal fade" id="modalJemput" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="invite">
            <div class="modal-header" style="border-color:var(--mbas-border)">
                <div><h5 class="modal-title fw-bold">Jemput Admin Baharu</h5><div class="small text-muted">Admin akan menetapkan kata laluan sendiri melalui pautan jemputan</div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Nama Penuh</label><input class="form-control" name="name" required value="<?= e($old['name'] ?? '') ?>"></div>
                    <div class="col-md-6"><label class="form-label">E-mel Rasmi</label><input type="email" class="form-control" name="email" required placeholder="nama@mbas.gov.my" value="<?= e($old['email'] ?? '') ?>"></div>
                    <div class="col-md-6"><label class="form-label">ID Pengguna</label><input class="form-control" name="username" id="inviteUid" required pattern="[a-z][a-z0-9._]{2,29}" placeholder="cth: faizal.r" value="<?= e($old['username'] ?? '') ?>"><div class="form-text">Huruf kecil, nombor, titik atau garis bawah.</div></div>
                    <div class="col-md-6"><label class="form-label">Jawatan / Jabatan</label><input class="form-control" name="unit" placeholder="cth: Jabatan Perbendaharaan" value="<?= e($old['unit'] ?? '') ?>"></div>
                </div>
                <hr style="border-color:var(--mbas-border)" class="my-4">
                <label class="form-label mb-2">Kebenaran Modul <span class="text-muted fw-normal">— admin hanya akan nampak modul yang dipilih</span></label>
                <?= perm_picker('inv', $old['perms'] ?? []) ?>
            </div>
            <div class="modal-footer" style="border-color:var(--mbas-border)">
                <span class="small text-muted me-auto"><span data-count>0</span> modul dipilih</span>
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-send"></i> Jana Jemputan</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== Modal: Kemaskini Kebenaran ===== -->
<div class="modal fade" id="modalPerms" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="perms"><input type="hidden" name="id" id="permsId">
            <div class="modal-header" style="border-color:var(--mbas-border)">
                <div><h5 class="modal-title fw-bold">Kebenaran Modul</h5><div class="small text-muted" id="permsName"></div></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <?= perm_picker('ed', []) ?>
                <div class="alert-mbas mt-4"><i class="bi bi-info-circle"></i><div>Perubahan berkuat kuasa serta-merta. Menu dan dashboard admin akan dikemaskini pada halaman seterusnya yang dibuka.</div></div>
            </div>
            <div class="modal-footer" style="border-color:var(--mbas-border)">
                <span class="small text-muted me-auto"><span data-count>0</span> modul dipilih</span>
                <button type="button" class="btn btn-light-mbas" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-mbas"><i class="bi bi-check-lg"></i> Simpan Kebenaran</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Kiraan & templat dalam setiap modal
    document.querySelectorAll('.modal form').forEach(function (form) {
        var boxes = form.querySelectorAll('input[name="perms[]"]'), out = form.querySelector('[data-count]');
        function count() { out.textContent = Array.prototype.filter.call(boxes, function (b) { return b.checked; }).length; }
        boxes.forEach(function (b) { b.addEventListener('change', count); });
        form.querySelectorAll('[data-preset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var p = btn.dataset.preset, list = p.split(',');
                boxes.forEach(function (b) { b.checked = p === '*' || list.indexOf(b.value) > -1; }); count();
            });
        });
        form.querySelectorAll('[data-group-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var grid = btn.closest('.perm-group').nextElementSibling, inputs = grid.querySelectorAll('input');
                var all = Array.prototype.every.call(inputs, function (i) { return i.checked; });
                inputs.forEach(function (i) { i.checked = !all; }); count();
            });
        });
        form._count = count; count();
    });

    // Buka modal kebenaran dengan data admin
    var pm = document.getElementById('modalPerms');
    document.querySelectorAll('[data-edit-perms]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var perms = JSON.parse(btn.dataset.perms);
            document.getElementById('permsId').value = btn.dataset.id;
            document.getElementById('permsName').textContent = btn.dataset.name + ' (@' + btn.dataset.id + ')';
            pm.querySelectorAll('input[name="perms[]"]').forEach(function (b) { b.checked = perms.indexOf(b.value) > -1; });
            pm.querySelector('form')._count();
            bootstrap.Modal.getOrCreateInstance(pm).show();
        });
    });

    // Cadangan ID pengguna dari e-mel
    var em = document.querySelector('#modalJemput [name=email]'), uid = document.getElementById('inviteUid');
    em.addEventListener('blur', function () { if (!uid.value && em.value.indexOf('@') > 0) uid.value = em.value.split('@')[0].toLowerCase().replace(/[^a-z0-9._]/g, ''); });

    if (location.hash === '#jemput') bootstrap.Modal.getOrCreateInstance(document.getElementById('modalJemput')).show();
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
