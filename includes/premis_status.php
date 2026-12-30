<?php
/**
 * Status premis (Disewa / Kosong) berdasarkan rekod sewaan — satu definisi untuk semua modul.
 *  - Disewa (rented): sekurang-kurangnya satu sewaan Aktif yang meliputi tarikh hari ini
 *    (tarikh mula <= hari ini <= tarikh tamat).
 *  - Kosong (vacant): tiada sewaan Aktif yang meliputi tarikh hari ini.
 *  - Penyelenggaraan / Tidak Aktif ditetapkan manual.
 * Digunakan oleh status lot Rumah Kedai (includes/rumah_kedai.php) dan semakan Lulus (includes/permohonan.php).
 * Penyelarasan berkala status premis (premis_sync_all / premis_sync_status) telah dibuang dalam Fasa 4.1.
 */

/** Syarat SQL: sewaan r ialah sewaan Aktif yang meliputi hari ini (gunakan alias p untuk premis). */
const PREMIS_SQL_ACTIVE_NOW = "r.premise_id = p.id AND r.status = 'active' AND r.start_date <= CURDATE() AND r.end_date >= CURDATE()";

/** Bilangan sewaan aktif yang meliputi hari ini bagi satu premis. */
function premis_active_now($premiseId)
{
    return (int)db_value('SELECT COUNT(*) FROM rentals r JOIN premises p ON p.id = ? WHERE ' . PREMIS_SQL_ACTIVE_NOW, [$premiseId]);
}
