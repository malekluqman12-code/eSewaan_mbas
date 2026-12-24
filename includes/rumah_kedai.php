<?php
/**
 * Rumah Kedai MBAS: lokasi (locations.is_rumah_kedai = 1) dan lot (premises) untuk modul Cari Lot.
 * Skop sistem: Rumah Kedai SAHAJA. Lokasi lain dalam jadual `locations` tidak dipaparkan kepada pemohon.
 * Lihat database/migrasi_rumah_kedai.sql.
 *
 * Status kekosongan lot (dikira daripada data sebenar):
 *   tidak_tersedia : premis disewa / penyelenggaraan / tidak aktif, ATAU ada sewaan aktif hari ini,
 *                    ATAU ada permohonan yang telah Lulus bagi lot tersebut
 *   proses         : ada permohonan yang masih diproses (Menunggu Semakan / Diterima / Temu Duga)
 *   kosong         : selain di atas (boleh dipilih)
 */
require_once __DIR__ . '/permohonan.php';
require_once __DIR__ . '/premis_status.php';

const LOT_STATUS = ['kosong' => 'Kosong / Tersedia', 'proses' => 'Dalam Proses Permohonan', 'tidak_tersedia' => 'Tidak Tersedia'];
const LOT_STATUS_EN = ['kosong' => 'Vacant / Available', 'proses' => 'Application in Progress', 'tidak_tersedia' => 'Not Available'];
const LOT_WARNA = ['kosong' => 'success', 'proses' => 'warning', 'tidak_tersedia' => 'danger'];

/** Adakah migrasi Rumah Kedai telah dijalankan (medan is_rumah_kedai wujud)? */
function rk_ready()
{
    static $ok = null;
    if ($ok === null) $ok = (bool)db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
                                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'locations' AND COLUMN_NAME = 'is_rumah_kedai'");
    return $ok;
}

/** Ungkapan SQL status lot (alias p = premises). */
function rk_sql_status()
{
    $in = "'" . implode("','", PERMOHONAN_DALAM_PROSES) . "'";
    $app = permohonan_ready()
        ? ["EXISTS (SELECT 1 FROM applications a WHERE a.premise_id = p.id AND a.status = 'approved')",
           "EXISTS (SELECT 1 FROM applications a WHERE a.premise_id = p.id AND a.status IN ($in))"]
        : ['0', '0'];
    return "CASE
              WHEN p.status IN ('rented', 'maintenance', 'inactive')
                OR EXISTS (SELECT 1 FROM rentals r WHERE " . PREMIS_SQL_ACTIVE_NOW . ")
                OR {$app[0]} THEN 'tidak_tersedia'
              WHEN {$app[1]} THEN 'proses'
              ELSE 'kosong'
            END";
}

/** Senarai lokasi Rumah Kedai aktif berserta bilangan lot direkod & lot kosong. */
function rk_lokasi()
{
    if (!rk_ready()) return [];
    return db_run("SELECT l.id, l.code, l.name, l.address, l.total_units,
                          COUNT(p.id) AS lot_direkod,
                          COALESCE(SUM(p.id IS NOT NULL AND " . rk_sql_status() . " = 'kosong'), 0) AS lot_kosong
                     FROM locations l
                LEFT JOIN premises p ON p.location_id = l.id
                    WHERE l.is_rumah_kedai = 1 AND l.status = 'active'
                 GROUP BY l.id
                 ORDER BY l.code")->fetchAll();
}

/** Asas pertanyaan lot Rumah Kedai (lokasi Rumah Kedai yang aktif sahaja). */
function rk_lot_from()
{
    return "FROM premises p JOIN locations l ON l.id = p.location_id
            WHERE l.is_rumah_kedai = 1 AND l.status = 'active'";
}

/**
 * Cari lot. $f: q (nama lokasi / no. lot), lokasi (id), status (kosong|proses|tidak_tersedia).
 * Pulangkan [jumlah, senarai].
 */
function rk_cari_lot(array $f, $limit, $offset)
{
    if (!rk_ready()) return [0, []];
    $where = ''; $args = [];
    if ($f['q'] !== '') {
        $where .= ' AND (l.name LIKE ? OR p.lot_no LIKE ? OR p.code LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%'; array_push($args, $like, $like, $like);   // % _ \ dicari sebagai aksara biasa
    }
    if ($f['lokasi']) { $where .= ' AND l.id = ?'; $args[] = (int)$f['lokasi']; }
    $st = rk_sql_status();
    if ($f['status'] !== '') { $where .= " AND ($st) = ?"; $args[] = $f['status']; }
    $total = (int)db_value('SELECT COUNT(*) ' . rk_lot_from() . $where, $args);
    $rows = db_run("SELECT p.id, p.code, p.lot_no, l.id AS location_id, l.name AS location, ($st) AS lot_status
                    " . rk_lot_from() . $where . "
                    ORDER BY l.code, p.lot_no LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $args)->fetchAll();
    return [$total, $rows];
}

/** Butiran satu lot Rumah Kedai (null jika bukan lot Rumah Kedai). */
function rk_lot($id)
{
    if (!rk_ready()) return null;
    return db_row("SELECT p.id, p.code, p.lot_no, p.size_desc, p.monthly_rent, p.notes,
                          l.id AS location_id, l.name AS location, l.address, (" . rk_sql_status() . ") AS lot_status
                   " . rk_lot_from() . ' AND p.id = ?', [(int)$id]);
}

/** Lencana status lot (ikut bahasa semasa). */
function rk_badge($code)
{
    $label = current_lang() === 'en' ? (LOT_STATUS_EN[$code] ?? $code) : (LOT_STATUS[$code] ?? $code);
    return '<span class="badge-status badge-' . (LOT_WARNA[$code] ?? 'neutral') . '">' . e($label) . '</span>';
}
