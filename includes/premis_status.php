<?php
/**
 * Status premis (Disewa / Kosong) berdasarkan rekod sewaan — satu definisi untuk semua modul.
 *  - Disewa (rented): sekurang-kurangnya satu sewaan Aktif yang meliputi tarikh hari ini
 *    (tarikh mula <= hari ini <= tarikh tamat).
 *  - Kosong (vacant): tiada sewaan Aktif yang meliputi tarikh hari ini.
 *  - Penyelenggaraan / Tidak Aktif ditetapkan manual dan tidak disentuh oleh penyelarasan.
 *
 * Penyelarasan berkala (premis_sync_all) hanya berjalan jika tetapan `premis_sync_auto` = '1'
 * dalam jadual settings. Tiada tetapan ini → penyelarasan berkala MATI.
 */

/** Syarat SQL: sewaan r ialah sewaan Aktif yang meliputi hari ini (gunakan alias p untuk premis). */
const PREMIS_SQL_ACTIVE_NOW = "r.premise_id = p.id AND r.status = 'active' AND r.start_date <= CURDATE() AND r.end_date >= CURDATE()";

/** Status yang tidak diselaraskan secara automatik */
const PREMIS_MANUAL_STATUS = ['maintenance', 'inactive'];

/** Bilangan sewaan aktif yang meliputi hari ini bagi satu premis. */
function premis_active_now($premiseId)
{
    return (int)db_value('SELECT COUNT(*) FROM rentals r JOIN premises p ON p.id = ? WHERE ' . PREMIS_SQL_ACTIVE_NOW, [$premiseId]);
}

/**
 * Selaraskan status satu premis dengan rekod sewaannya dan rekodkan dalam Audit Log.
 * Pulangkan status baharu jika berubah, atau null jika tiada perubahan.
 */
function premis_sync_status($premiseId, $source = null)
{
    $p = db_row('SELECT p.id, p.status, (SELECT COUNT(*) FROM rentals r WHERE ' . PREMIS_SQL_ACTIVE_NOW . ') AS n_now
                   FROM premises p WHERE p.id = ?', [$premiseId]);
    if (!$p || in_array($p['status'], PREMIS_MANUAL_STATUS, true)) return null;
    $new = $p['n_now'] > 0 ? 'rented' : 'vacant';
    if ($new === $p['status']) return null;
    db_run('UPDATE premises SET status = ? WHERE id = ? AND status = ?', [$new, $premiseId, $p['status']]);
    $newVals = ['status' => $new];
    if ($source) $newVals['sumber'] = $source;
    audit_log('premises.status_sync', 'premises', (int)$premiseId, ['status' => $p['status']], $newVals);
    return $new;
}

/** Adakah penyelarasan berkala dihidupkan? */
function premis_sync_auto_enabled()
{
    static $on = null;
    if ($on === null) $on = (string)db_value("SELECT setting_value FROM settings WHERE setting_key = 'premis_sync_auto'") === '1';
    return $on;
}

/**
 * Penyelarasan berkala: semak semua premis yang statusnya tidak sepadan dengan sewaan
 * (contoh: sewaan telah melepasi tarikh tamat, atau sewaan bermula hari ini).
 * Dipanggil semasa staf membuka Dashboard, Pengurusan Premis dan Pengurusan Sewaan.
 * Selamat dipanggil berulang kali: hanya premis yang tidak sepadan dikemas kini.
 * Pulangkan bilangan premis yang dikemas kini.
 */
function premis_sync_all()
{
    if (!premis_sync_auto_enabled()) return 0;
    $ids = db_run("SELECT p.id FROM premises p
                    WHERE p.status NOT IN ('maintenance', 'inactive')
                      AND p.status <> IF(EXISTS (SELECT 1 FROM rentals r WHERE " . PREMIS_SQL_ACTIVE_NOW . "), 'rented', 'vacant')")
              ->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return 0;
    if ((int)db_value("SELECT GET_LOCK('esewaan_premis_sync', 5)") !== 1) return 0;
    $n = 0;
    try {
        foreach ($ids as $id) {
            try {
                db()->beginTransaction();
                if (premis_sync_status((int)$id, 'penyelarasan berkala') !== null) $n++;
                db()->commit();
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[eSewaan MBAS] penyelarasan premis ' . $id . ' gagal: ' . $e->getMessage());
            }
        }
    } finally {
        db_value("SELECT RELEASE_LOCK('esewaan_premis_sync')");
    }
    return $n;
}
